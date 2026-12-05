<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class IconButtonLabelTest extends TestCase
{
    /**
     * A button or link that shows no text on a phone (only an icon, or text hidden below sm/md/lg)
     * must carry an aria-label, or screen readers announce it as just "button".
     */
    public function test_buttons_that_show_no_text_on_a_phone_have_an_aria_label(): void
    {
        $unlabeled = [];
        $root = dirname(__DIR__, 2).'/resources/js';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'vue') {
                continue;
            }
            foreach ($this->unlabeledButtons((string) file_get_contents($file->getPathname())) as $line) {
                $unlabeled[] = str_replace($root.DIRECTORY_SEPARATOR, '', $file->getPathname()).":{$line}";
            }
        }

        $this->assertSame([], $unlabeled, 'Icon-only buttons without aria-label');
    }

    public function test_the_check_tells_icon_only_buttons_from_buttons_with_text(): void
    {
        $template = <<<'VUE'
            <template>
                <button @click="a"><X class="size-4" /></button>
                <button :aria-label="t('common.close')"><X /></button>
                <button><Play /><span class="hidden sm:inline">{{ t('player.play') }}</span></button>
                <button><Play />{{ t('player.play') }}</button>
            </template>
            VUE;

        $this->assertSame([2, 4], $this->unlabeledButtons($template));
    }

    /**
     * @return list<int> line numbers of buttons/links with no visible text on a phone and no accessible name
     */
    private function unlabeledButtons(string $source): array
    {
        $templateStart = strpos($source, '<template');
        if ($templateStart === false) {
            return [];
        }

        preg_match_all('/<(button|Link)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', $source, $matches, PREG_OFFSET_CAPTURE, $templateStart);

        $lines = [];
        foreach ($matches[0] as $index => [$tag, $offset]) {
            $name = $matches[1][$index][0];
            $attributes = $matches[2][$index][0];
            if (str_contains($attributes, 'aria-label')) {
                continue;
            }

            $close = strpos($source, "</{$name}>", $offset);
            $inner = $close === false ? '' : substr($source, $offset + strlen($tag), $close - $offset - strlen($tag));
            $visible = preg_replace('/<(\w+)[^>]*class="[^"]*\b(hidden (sm|md|lg|xl):(inline|block|flex|inline-flex|inline-block)|sr-only)\b[^"]*"[^>]*>.*?<\/\1>/s', '', $inner);
            $visible = preg_replace('/<!--.*?-->|<[^>]+>/s', '', (string) $visible);

            if (trim((string) $visible) === '') {
                $lines[] = substr_count($source, "\n", 0, $offset) + 1;
            }
        }

        return $lines;
    }
}
