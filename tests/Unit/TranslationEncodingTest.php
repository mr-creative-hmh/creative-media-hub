<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TranslationEncodingTest extends TestCase
{
    /**
     * UTF-8 Arabic read back as Windows-1256 or Latin-1 turns into pairs like "ط§" / "ظ„" or "Ø§" / "Ù„".
     */
    public function test_translation_files_hold_no_garbled_arabic(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $contents = (string) file_get_contents(dirname(__DIR__, 2)."/resources/js/i18n/{$locale}.json");

            $this->assertDoesNotMatchRegularExpression('/ط§|ظ„|ظ…|ط±|Ø§|Ù„/u', $contents, "{$locale}.json contains garbled Arabic");
        }
    }
}
