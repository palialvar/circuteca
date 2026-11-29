<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Book;
use App\Models\User;
use App\Services\BookCoverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ManualBookCoverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    private function upload(UploadedFile $cover, array $changes = [])
    {
        return $this->post('/api/library/manual', array_replace([
            'title' => 'Libro con portada',
            'reading_status' => 'to_read',
            'cover' => $cover,
        ], $changes), ['Accept' => 'application/json']);
    }

    public function test_supported_covers_use_unique_files_and_store_only_relative_paths(): void
    {
        $paths = [];
        foreach (['jpg', 'png', 'webp'] as $extension) {
            $response = $this->upload(UploadedFile::fake()->image('portada.'.$extension, 100, 150), [
                'title' => 'Libro '.$extension,
            ])->assertCreated();
            $book = Book::findOrFail($response->json('book_id'));
            $path = $book->getRawOriginal('thumbnail');
            $this->assertStringStartsWith('book-covers/', $path);
            $this->assertStringNotContainsString('portada', $path);
            $response->assertJsonPath('book.thumbnail', url('/storage/'.$path));
            Storage::disk('public')->assertExists($path);
            $paths[] = $path;
        }
        $this->assertCount(3, array_unique($paths));
        $this->assertCount(3, Storage::disk('public')->allFiles());
        Http::assertNothingSent();
    }

    public function test_size_dimensions_and_file_types_are_enforced_before_saving(): void
    {
        $files = [
            UploadedFile::fake()->image('grande.jpg')->size(2049),
            UploadedFile::fake()->image('ancha.png', 2001, 10),
            UploadedFile::fake()->image('alta.jpg', 10, 3001),
            UploadedFile::fake()->create('archivo.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('falsa.jpg', 10, 'text/plain'),
            UploadedFile::fake()->createWithContent('imagen.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ];
        foreach ($files as $file) {
            $this->upload($file)->assertUnprocessable()->assertJsonValidationErrors('cover');
        }
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('library_items', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_maximum_allowed_dimensions_and_size_are_accepted(): void
    {
        $this->upload(UploadedFile::fake()->image('limite.png', 2000, 3000)->size(2048))
            ->assertCreated();
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_large_images_are_resized_and_only_the_optimized_webp_is_stored(): void
    {
        $response = $this->upload(UploadedFile::fake()->image('foto.png', 2000, 3000))->assertCreated();
        $path = Book::findOrFail($response->json('book_id'))->getRawOriginal('thumbnail');
        $contents = Storage::disk('public')->get($path);
        $size = getimagesizefromstring($contents);

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame('image/webp', $size['mime']);
        $this->assertSame([800, 1200], [$size[0], $size[1]]);
        $this->assertLessThanOrEqual(BookCoverService::TARGET_BYTES, strlen($contents));
        $this->assertSame([$path], Storage::disk('public')->allFiles());
    }

    public function test_landscape_and_small_covers_keep_their_proportions_without_upscaling(): void
    {
        foreach ([[1600, 800, 800, 400], [100, 150, 100, 150]] as $index => [$width, $height, $expectedWidth, $expectedHeight]) {
            $response = $this->upload(UploadedFile::fake()->image('portada.png', $width, $height), [
                'title' => 'Proporciones '.$index,
            ])->assertCreated();
            $path = Book::findOrFail($response->json('book_id'))->getRawOriginal('thumbnail');
            $size = getimagesizefromstring(Storage::disk('public')->get($path));
            $this->assertSame([$expectedWidth, $expectedHeight], [$size[0], $size[1]]);
        }
    }

    public function test_detailed_photos_are_reduced_further_when_quality_alone_exceeds_the_size_limit(): void
    {
        $source = imagecreatetruecolor(800, 1200);
        $pixels = random_bytes(800 * 1200 * 3);
        $offset = 0;

        for ($y = 0; $y < 1200; $y++) {
            for ($x = 0; $x < 800; $x++) {
                $color = (ord($pixels[$offset++]) << 16)
                    | (ord($pixels[$offset++]) << 8)
                    | ord($pixels[$offset++]);
                imagesetpixel($source, $x, $y, $color);
            }
        }

        ob_start();
        imagejpeg($source, null, 95);
        $jpeg = ob_get_clean();
        unset($source, $pixels);

        $response = $this->upload(UploadedFile::fake()->createWithContent('foto-detallada.jpg', $jpeg))
            ->assertCreated();
        $path = Book::findOrFail($response->json('book_id'))->getRawOriginal('thumbnail');
        $contents = Storage::disk('public')->get($path);
        $size = getimagesizefromstring($contents);

        $this->assertSame('image/webp', $size['mime']);
        $this->assertLessThanOrEqual(BookCoverService::TARGET_BYTES, strlen($contents));
        $this->assertLessThan(800, $size[0]);
        $this->assertLessThan(1200, $size[1]);
        $this->assertEqualsWithDelta(2 / 3, $size[0] / $size[1], 0.005);
        $this->assertSame([$path], Storage::disk('public')->allFiles());
    }

    public function test_all_exif_orientations_are_applied_and_metadata_is_removed(): void
    {
        $source = imagecreatetruecolor(120, 80);
        $colors = [[240, 10, 10], [10, 240, 10], [10, 10, 240], [240, 240, 10]];
        foreach ($colors as $index => [$red, $green, $blue]) {
            $left = ($index % 2) * 60;
            $top = intdiv($index, 2) * 40;
            imagefilledrectangle($source, $left, $top, $left + 59, $top + 39, imagecolorallocate($source, $red, $green, $blue));
        }
        ob_start();
        imagejpeg($source, null, 95);
        $jpeg = ob_get_clean();
        unset($source);

        foreach ([1 => 0, 2 => 1, 3 => 3, 4 => 2, 5 => 0, 6 => 2, 7 => 3, 8 => 1] as $orientation => $topLeftColor) {
            $exif = "Exif\0\0II".pack('vVv', 42, 8, 1)
                .pack('vvVv', 0x0112, 3, 1, $orientation)."\0\0".pack('V', 0);
            $oriented = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
            $response = $this->upload(UploadedFile::fake()->createWithContent('celular.jpg', $oriented), [
                'title' => 'Orientación '.$orientation,
            ])->assertCreated();
            $path = Book::findOrFail($response->json('book_id'))->getRawOriginal('thumbnail');
            $contents = Storage::disk('public')->get($path);
            $image = imagecreatefromstring($contents);
            $this->assertSame($orientation >= 5 ? [80, 120] : [120, 80], [imagesx($image), imagesy($image)]);
            $pixel = imagecolorsforindex($image, imagecolorat($image, 10, 10));
            foreach (['red', 'green', 'blue'] as $channel => $name) {
                $this->assertEqualsWithDelta($colors[$topLeftColor][$channel], $pixel[$name], 25);
            }
            $this->assertStringNotContainsString('Exif', $contents);
            unset($image);
        }
    }

    public function test_transparency_is_preserved(): void
    {
        $source = imagecreatetruecolor(40, 60);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
        ob_start();
        imagepng($source);
        $png = ob_get_clean();
        unset($source);

        $response = $this->upload(UploadedFile::fake()->createWithContent('transparente.png', $png))->assertCreated();
        $path = Book::findOrFail($response->json('book_id'))->getRawOriginal('thumbnail');
        $image = imagecreatefromstring(Storage::disk('public')->get($path));
        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 5, 5))['alpha']);
        unset($image);
    }

    public function test_duplicate_warning_removes_only_the_unconfirmed_cover(): void
    {
        $first = $this->upload(UploadedFile::fake()->image('primera.jpg'))->assertCreated();
        $firstPath = Book::findOrFail($first->json('book_id'))->getRawOriginal('thumbnail');
        $this->upload(UploadedFile::fake()->image('segunda.jpg'))->assertConflict();
        $this->assertSame([$firstPath], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('activities', 1);

        $second = $this->upload(UploadedFile::fake()->image('segunda.jpg'), ['confirm_duplicate' => '1'])
            ->assertCreated();
        $secondPath = Book::findOrFail($second->json('book_id'))->getRawOriginal('thumbnail');
        $this->assertSame($firstPath, $secondPath);
        $this->assertSame($first->json('book_id'), $second->json('book_id'));
        $this->assertSame([$firstPath], Storage::disk('public')->allFiles());
    }

    public function test_storage_failure_does_not_create_database_records(): void
    {
        Storage::shouldReceive('disk')->with('public')->andThrow(new RuntimeException('Disco no disponible.'));
        $this->upload(UploadedFile::fake()->image('portada.jpg'))->assertStatus(500);
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('library_items', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_database_failure_rolls_back_records_and_removes_the_new_cover(): void
    {
        Storage::disk('public')->put('book-covers/existente.jpg', 'conservar');
        $event = 'eloquent.creating: '.Activity::class;
        Event::listen($event, function (): void {
            throw new RuntimeException('Fallo simulado al registrar actividad.');
        });
        try {
            $this->upload(UploadedFile::fake()->image('portada.jpg'))->assertStatus(500);
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('library_items', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertSame(['book-covers/existente.jpg'], Storage::disk('public')->allFiles());
        $this->upload(UploadedFile::fake()->image('portada.jpg'))->assertCreated();
    }
}
