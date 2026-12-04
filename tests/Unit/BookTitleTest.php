<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Support\BookTitle;
use PHPUnit\Framework\TestCase;

class BookTitleTest extends TestCase
{
    public function test_uppercase_titles_are_presented_as_sentences(): void
    {
        foreach ([
            'CIEN AÑOS DE SOLEDAD' => 'Cien años de soledad',
            'ESTUCHE CUENTOS DE LA DRAGONLANCE (1a TRILOGIA)' => 'Estuche cuentos de la dragonlance (1a trilogia)',
            '1984: UNA NOVELA' => '1984: Una novela',
            '«ÁRBOLES»' => '«Árboles»',
            'El Señor de los Anillos' => 'El Señor de los Anillos',
            '1984' => '1984',
            '' => '',
        ] as $original => $expected) {
            $this->assertSame($expected, BookTitle::sentenceCase((string) $original));
        }
    }

    public function test_only_google_titles_are_adjusted_and_raw_metadata_is_preserved(): void
    {
        $book = new Book(['title' => 'UNA NOVELA', 'google_volume_id' => 'google-id']);
        $this->assertSame('Una novela', $book->title);
        $this->assertSame('UNA NOVELA', $book->getAttributes()['title']);
        $this->assertSame('Una novela', $book->toArray()['title']);
        $book->google_volume_id = null;
        $this->assertSame('UNA NOVELA', $book->title);
    }
}
