<?php

namespace Tests\Unit;

use App\Support\BookDescription;
use PHPUnit\Framework\TestCase;

class BookDescriptionTest extends TestCase
{
    public function test_entities_are_decoded_without_losing_accents_or_plain_text(): void
    {
        $this->assertSame('Drácula: "Una historia" & más',
            BookDescription::plainText('<p>Dr&aacute;cula: &quot;Una historia&quot; &amp; m&aacute;s</p>'));
        $this->assertSame("'Crimen'", BookDescription::plainText('&#39;Crimen&#x27;'));
        $this->assertSame('Sinopsis normal con ñ y tildes.', BookDescription::plainText('Sinopsis normal con ñ y tildes.'));
        $this->assertNull(BookDescription::plainText(null));
        $this->assertSame('', BookDescription::plainText(''));
    }
}
