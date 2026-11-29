<?php

/** Genera vistas previas con datos ficticios en SQLite en memoria, sin enviar correos. */

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\LibraryItem;
use App\Models\User;
use App\Notifications\BookRequestReceivedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\WelcomeNotification;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local', 'testing')) {
    fwrite(STDERR, "Las vistas previas solo se generan en local o testing.\n");
    exit(1);
}

config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.url' => null,
    'cache.default' => 'array',
    'mail.default' => 'array',
    'frontend.url' => 'https://circuteca.com.ar',
]);
DB::purge('sqlite');

// Las migraciones y los ejemplos existen únicamente durante este proceso.
if (DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('La vista previa requiere una base de datos en memoria.');
}
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

$owner = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
$reader = User::factory()->create(['name' => 'Lucía', 'email' => 'lucia@example.com']);
$book = Book::create([
    'identity_key' => 'preview:email',
    'title' => 'El Principito',
    'authors' => ['Antoine de Saint-Exupéry'],
]);
$item = LibraryItem::create([
    'user_id' => $owner->id,
    'book_id' => $book->id,
    'reading_status' => 'read',
    'availability_status' => 'available_for_loan_and_gift',
]);

$messages = [
    'bienvenida' => (new WelcomeNotification($owner->email))->toMail($owner),
    'recuperar-contrasena' => (new ResetPasswordNotification('token-ficticio-no-valido', $owner->email))->toMail($owner),
];
foreach (['prestamo' => 'loan', 'regalo' => 'gift'] as $name => $type) {
    $request = BookRequest::create([
        'library_item_id' => $item->id,
        'owner_id' => $owner->id,
        'requester_id' => $reader->id,
        'type' => $type,
        'status' => 'pending',
    ]);
    $messages[$name] = (new BookRequestReceivedNotification($request->id))->toMail($owner);
}

$directory = storage_path('app/private/mail-previews');
if (! is_dir($directory)) {
    mkdir($directory, 0755, true);
}
// Solo las vistas previas llevan el logo incorporado para abrirlas sin conexión.
$logo = 'data:image/png;base64,'.base64_encode(file_get_contents(base_path('frontend/public/logo.png')));
foreach ($messages as $name => $message) {
    $html = str_replace('https://circuteca.com.ar/logo.png', $logo, (string) $message->render());
    file_put_contents($directory.'/'.$name.'.html', $html);
    fwrite(STDOUT, $directory.'/'.$name.".html\n");
}
fwrite(STDOUT, "Se generaron cuatro vistas previas. No se enviaron correos ni se modificó la base local.\n");
