<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Tests\unit;

use ErnestDefoe\Estuary\Text;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    #[Test]
    public function it_keeps_the_words_and_drops_the_markup(): void
    {
        $this->assertSame(
            'Hello world, see the guide. Bold & done.',
            Text::excerpt("# Hello world,\n\n![pic](a.png) see [the guide](https://x.test).\n\n```php\necho 1;\n```\n**Bold** &amp; [b]done[/b]."),
        );
    }

    #[Test]
    public function it_cuts_long_text_at_a_word(): void
    {
        $excerpt = Text::excerpt(str_repeat('word ', 100), 22);

        $this->assertSame('word word word word…', $excerpt);
    }

    #[Test]
    public function nothing_left_is_null(): void
    {
        $this->assertNull(Text::excerpt('<p> </p>'));
        $this->assertNull(Text::excerpt(null));
    }
}
