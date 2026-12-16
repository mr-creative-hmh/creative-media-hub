<?php

namespace Tests\Unit;

use App\Services\Organizer\SceneNameParserService;
use App\Services\Organizer\ZeroKeyGenreClassifierService;
use Tests\TestCase;

class ZeroKeyGenreClassifierTest extends TestCase
{
    protected ZeroKeyGenreClassifierService $service;

    protected SceneNameParserService $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ZeroKeyGenreClassifierService::class);
        $this->parser = app(SceneNameParserService::class);
    }

    public function test_classifies_major_titles(): void
    {
        $res1 = $this->service->resolveGenres('Oppenheimer');
        $this->assertEquals('History', $res1['primary']);

        $res2 = $this->service->resolveGenres('Shrek');
        $this->assertEquals('Animation', $res2['primary']);

        $res3 = $this->service->resolveGenres('The Hangover');
        $this->assertEquals('Comedy', $res3['primary']);

        $res4 = $this->service->resolveGenres('Interstellar');
        $this->assertEquals('Science Fiction', $res4['primary']);

        $res5 = $this->service->resolveGenres('Harry Potter and the Goblet of Fire');
        $this->assertEquals('Fantasy', $res5['primary']);
    }

    public function test_franchise_inheritance(): void
    {
        $res = $this->service->resolveGenres('Tokyo Drift', 'Fast & Furious');
        $this->assertEquals('Action', $res['primary']);
    }

    public function test_franchise_detection_from_numbered_folders(): void
    {
        $parsed = $this->parser->parse('H:/Entertainment/Movies/Fast & Furious/1/The Fast and the Furious (2001).mkv');
        $this->assertEquals('Fast & Furious', $parsed['collection_name']);
        $this->assertEquals('movie', $parsed['type']);
        $this->assertEquals(2001, $parsed['year']);

        $parsed2 = $this->parser->parse('H:/Entertainment/Movies/Transformers/Transformers.One.2024.mkv');
        $this->assertEquals('Transformers', $parsed2['collection_name']);
    }

    public function test_weighted_multi_genre_scoring_for_movies_and_series(): void
    {
        // Animation takes priority BEFORE franchise map (Transformers -> Action, but Transformers One -> Animation)
        $transformersOne = $this->service->classify(
            'Transformers One',
            'Transformers Collection',
            ['Animation', 'Science Fiction', 'Adventure', 'Family']
        );
        $this->assertSame('Animation', $transformersOne['primary']);
        $this->assertSame('high', $transformersOne['confidence']);
        $this->assertFalse($transformersOne['needs_review']);

        // #1 Action beats #2 Thriller & #3 Crime (115 vs 85 vs 80)
        $johnWick = $this->service->classify('John Wick', 'John Wick Collection', ['Action', 'Thriller', 'Crime']);
        $this->assertSame('Action', $johnWick['primary']);

        // [Thriller, Comedy, Mystery] -> Thriller (115), Comedy (105), Mystery (80), NEVER Action
        $simpleFavor = $this->service->classify('A Simple Favor', null, ['Thriller', 'Comedy', 'Mystery']);
        $this->assertSame('Thriller', $simpleFavor['primary']);
        $this->assertSame(['Thriller', 'Comedy', 'Mystery'], $simpleFavor['all']);

        // [Mystery, Thriller] -> Mystery (135 vs 85)
        $verity = $this->service->classify('Verity', null, ['Mystery', 'Thriller']);
        $this->assertSame('Mystery', $verity['primary']);

        // [Drama, Crime, Thriller] -> Crime (105) beats Drama umbrella (100) and Thriller (60)
        $unabomber = $this->service->classify('UNABOMBER', null, ['Drama', 'Crime', 'Thriller']);
        $this->assertSame('Crime', $unabomber['primary']);

        // Single Drama stays Drama cleanly
        $deadPoets = $this->service->classify('Dead Poets Society', null, ['Drama']);
        $this->assertSame('Drama', $deadPoets['primary']);

        // [Adventure, Thriller] -> Adventure (115) beats Thriller (85)
        $heartBeast = $this->service->classify('Heart of the Beast', null, ['Adventure', 'Thriller']);
        $this->assertSame('Adventure', $heartBeast['primary']);

        // Series compound tags: Sci-Fi & Fantasy expands cleanly without falling back to Action
        $dark = $this->service->classify('Dark', null, ['Mystery', 'Sci-Fi & Fantasy', 'Drama', 'Crime']);
        $this->assertSame('Mystery', $dark['primary']);
        $this->assertContains('Science Fiction', $dark['all']);
        $this->assertContains('Fantasy', $dark['all']);

        $sciFiSeries = $this->service->classify('Foundation', null, ['Sci-Fi & Fantasy', 'Drama']);
        $this->assertSame('Science Fiction', $sciFiSeries['primary']);

        $fantasySeries = $this->service->classify('Dragon Sorcerer Chronicles', null, ['Sci-Fi & Fantasy', 'Drama']);
        $this->assertSame('Fantasy', $fantasySeries['primary']);
    }

    public function test_false_positive_keywords_and_prefix_collisions_are_eliminated(): void
    {
        // Previously falsely classified as Indian / Arabic / Horror / Romance / Action
        $theHoliday = $this->service->classify('The Holiday', null, ['Comedy', 'Romance']);
        $this->assertSame('Comedy', $theHoliday['primary']);

        $zeroDarkThirty = $this->service->classify('Zero Dark Thirty', null, ['Thriller', 'Drama', 'History']);
        $this->assertSame('Thriller', $zeroDarkThirty['primary']);

        $fanboys = $this->service->classify('Fanboys', null, ['Comedy', 'Adventure']);
        $this->assertSame('Comedy', $fanboys['primary']);

        $kickAss = $this->service->classify('Kick-Ass', null, ['Action', 'Comedy']);
        $this->assertSame('Action', $kickAss['primary']);

        $goodnightMommy = $this->service->classify('Goodnight Mommy', null, ['Horror', 'Mystery']);
        $this->assertSame('Horror', $goodnightMommy['primary']);

        // Without metadata genres, unsafe short words/prefixes must NOT misclassify to wrong genres
        $smileyFace = $this->service->classify('Smiley Face');
        $this->assertNotSame('Horror', $smileyFace['primary']);

        $nobodyWants = $this->service->classify('Nobody Wants This');
        $this->assertNotSame('Action', $nobodyWants['primary']);

        $killBill = $this->service->classify('Kill Bill');
        $this->assertNotSame('Horror', $killBill['primary']);

        $braveheart = $this->service->classify('Braveheart');
        $this->assertNotSame('Romance', $braveheart['primary']);
    }

    public function test_unknown_titles_route_to_uncategorized_fallback_for_review(): void
    {
        $unknown = $this->service->classify('Totally Unlisted Indie Film 2026');
        $this->assertSame('Uncategorized', $unknown['primary']);
        $this->assertSame('fallback', $unknown['source']);
        $this->assertSame('low', $unknown['confidence']);
        $this->assertTrue($unknown['needs_review']);

        // Also supports configurable custom fallback genre
        $custom = $this->service->classify('Totally Unlisted Indie Film 2026', null, [], [], ['fallback_genre' => 'Drama']);
        $this->assertSame('Drama', $custom['primary']);
        $this->assertSame('low', $custom['confidence']);
        $this->assertTrue($custom['needs_review']);
    }
}
