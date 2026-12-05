<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Keeps the UI consistency work from drifting back (UI/UX plan, phase 8).
 *
 * The player (`components/player/*`) is LTR on purpose in every language, and `components/ui/*`
 * holds the vendored primitives, so both are left out of the direction check.
 */
class DesignDriftTest extends TestCase
{
    /** Physical left/right utilities that flip wrongly in Arabic; use ms/me/ps/pe/start/end instead. */
    private const PhysicalDirection = '/(?<![\w-])-?(?:(?:ml|mr|pl|pr|left|right|border-l|border-r|rounded-l|rounded-r|rounded-tl|rounded-tr|rounded-bl|rounded-br)-[\w\[\/.]+|text-left|text-right|border-l|border-r)(?![\w-])/';

    /** Raw palette hues that bypass the theme tokens (primary, accent, destructive, surface…). */
    private const RawPalette = '/(?<![\w-])(?:bg|text|border|from|to|via|ring|fill|stroke|shadow|outline|divide|caret|decoration)-(?:red|blue|cyan|slate)-\d/';

    /**
     * Full-screen layers allowed outside the shared dialog.
     *
     * @var list<string>
     */
    private const FullScreenLayers = [
        'components/common/AppAmbientBackground.vue', // page background, not an overlay
        'components/layout/MobileMenuDrawer.vue', // the drawer's own backdrop
        'pages/Watch/Show.vue', // the full-screen watch page
    ];

    public function test_layouts_use_logical_direction_classes(): void
    {
        $this->assertSame([], $this->linesMatching(self::PhysicalDirection, ['components/player/', 'components/ui/']), 'Physical direction classes (use ms/me/ps/pe/start/end)');
    }

    public function test_full_screen_overlays_go_through_the_shared_dialog(): void
    {
        $this->assertSame([], $this->linesMatching('/\bfixed inset-0\b/', ['components/player/', 'components/ui/', ...self::FullScreenLayers]), 'fixed inset-0 outside the dialog components (use BaseModal or PlayerPanel)');
    }

    public function test_colours_come_from_theme_tokens(): void
    {
        $this->assertSame([], $this->linesMatching(self::RawPalette, ['components/ui/']), 'Raw palette colours (use theme tokens)');
    }

    public function test_the_direction_check_tells_physical_from_logical_classes(): void
    {
        $flagged = ['ml-2', 'pr-1', '-right-1', 'left-0', 'text-right', 'sm:text-left', 'border-r', 'rounded-l-xl'];
        $allowed = ['ms-2', 'pe-1', '-end-1', 'start-0', 'text-end', 'border-e', 'rounded-s-xl', 'translate-x-1', 'scroll-pl', 'html-left'];

        foreach ($flagged as $class) {
            $this->assertMatchesRegularExpression(self::PhysicalDirection, "class=\"{$class}\"", $class);
        }
        foreach ($allowed as $class) {
            $this->assertDoesNotMatchRegularExpression(self::PhysicalDirection, "class=\"{$class}\"", $class);
        }
    }

    /**
     * @param  list<string>  $skip  path prefixes or files, relative to resources/js
     * @return list<string> "path:line" of each template line matching the pattern
     */
    private function linesMatching(string $pattern, array $skip): array
    {
        $found = [];
        $root = dirname(__DIR__, 2).'/resources/js/';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'vue') {
                continue;
            }

            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            foreach ($skip as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    continue 2;
                }
            }

            $source = (string) file_get_contents($file->getPathname());
            $templateStart = strpos($source, '<template');
            if ($templateStart === false) {
                continue;
            }

            foreach (explode("\n", substr($source, $templateStart)) as $index => $line) {
                if (preg_match($pattern, $line)) {
                    $found[] = $path.':'.(substr_count($source, "\n", 0, $templateStart) + $index + 1);
                }
            }
        }

        return $found;
    }
}
