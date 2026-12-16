<?php

namespace App\Services\Organizer;

use App\Models\AppSetting;

class ZeroKeyGenreClassifierService
{
    public const FALLBACK_GENRE = 'Uncategorized';

    /**
     * Official Canonical TMDB & Regional Genres.
     */
    public const GENRES = [
        'Arabic',
        'Indian',
        'Animation',
        'Action',
        'Adventure',
        'Comedy',
        'Crime',
        'Documentary',
        'Drama',
        'Family',
        'Fantasy',
        'History',
        'Horror',
        'Music',
        'Mystery',
        'Romance',
        'Science Fiction',
        'Thriller',
        'War',
        'Western',
    ];

    /**
     * Offline known titles mapping directly to canonical genres.
     *
     * @var array<mixed>
     */
    protected array $offlineTitleDb = [
        // Action
        'the dark knight' => 'Action',
        'the dark knight rises' => 'Action',
        'batman begins' => 'Action',
        'the batman' => 'Action',
        'mad max fury road' => 'Action',
        'furiosa' => 'Action',
        'furiosa a mad max saga' => 'Action',
        'die hard' => 'Action',
        'john wick' => 'Action',
        'gladiator' => 'Action',
        'gladiator ii' => 'Action',
        'top gun maverick' => 'Action',
        'mission impossible' => 'Action',
        'fast and furious' => 'Action',
        'furious 7' => 'Action',
        'fast x' => 'Action',
        'transformers' => 'Action',
        'bad boys' => 'Action',
        'bad boys ride or die' => 'Action',
        'twisters' => 'Action',
        'fall guy' => 'Action',
        'the fall guy' => 'Action',
        'monkey man' => 'Action',
        'godzilla x kong' => 'Action',
        'kingdom of the planet of the apes' => 'Action',
        '300' => 'Action',
        '300 rise of an empire' => 'Action',
        'the beekeeper' => 'Action',
        'wrath of man' => 'Action',
        'the gray man' => 'Action',
        'operation fortune' => 'Action',
        'the equalizer' => 'Action',
        'the expendables' => 'Action',
        'nobody' => 'Action',
        'bloodshot' => 'Action',
        'kate' => 'Action',

        // Animation (Dominates Action, Adventure, Family, Comedy)
        'shrek' => 'Animation',
        'toy story' => 'Animation',
        'finding nemo' => 'Animation',
        'finding dory' => 'Animation',
        'the lion king' => 'Animation',
        'spider-man into the spider-verse' => 'Animation',
        'spider-man across the spider-verse' => 'Animation',
        'spirited away' => 'Animation',
        'coco' => 'Animation',
        'wall-e' => 'Animation',
        'up' => 'Animation',
        'ratatouille' => 'Animation',
        'how to train your dragon' => 'Animation',
        'kung fu panda' => 'Animation',
        'inside out' => 'Animation',
        'inside out 2' => 'Animation',
        'despicable me' => 'Animation',
        'despicable me 2' => 'Animation',
        'despicable me 3' => 'Animation',
        'despicable me 4' => 'Animation',
        'minions' => 'Animation',
        'minions the rise of gru' => 'Animation',
        'minions & monsters' => 'Animation',
        'frozen' => 'Animation',
        'moana' => 'Animation',
        'moana 2' => 'Animation',
        'zootopia' => 'Animation',
        'the wild robot' => 'Animation',
        'flow' => 'Animation',
        'transformers one' => 'Animation',
        'arcane' => 'Animation',
        'rick and morty' => 'Animation',
        'avatar the last airbender' => 'Animation',
        'demon slayer' => 'Animation',
        'jujutsu kaisen' => 'Animation',
        'attack on titan' => 'Animation',
        'death note' => 'Animation',
        'the bad guys' => 'Animation',
        'the bad guys 2' => 'Animation',
        'the garfield movie' => 'Animation',
        'garfield' => 'Animation',
        'hoppers' => 'Animation',
        'the twits' => 'Animation',
        'ice age' => 'Animation',
        'madagascar' => 'Animation',
        'puss in boots' => 'Animation',
        'puss in boots the last wish' => 'Animation',
        'cars' => 'Animation',
        'sing' => 'Animation',
        'the boss baby' => 'Animation',
        'hotel transylvania' => 'Animation',
        'elemental' => 'Animation',
        'elio' => 'Animation',
        'encanto' => 'Animation',
        'soul' => 'Animation',
        'luca' => 'Animation',
        'turning red' => 'Animation',
        'lightyear' => 'Animation',
        'trolls' => 'Animation',
        'spongebob' => 'Animation',
        'tom and jerry' => 'Animation',
        'the super mario' => 'Animation',
        'chicken run' => 'Animation',

        // Comedy
        'the hangover' => 'Comedy',
        'superbad' => 'Comedy',
        'step brothers' => 'Comedy',
        'anchorman' => 'Comedy',
        'the mask' => 'Comedy',
        'dumb and dumber' => 'Comedy',
        'liar liar' => 'Comedy',
        'groundhog day' => 'Comedy',
        'shaun of the dead' => 'Comedy',
        'hot fuzz' => 'Comedy',
        'tropic thunder' => 'Comedy',
        'borat' => 'Comedy',
        'ted' => 'Comedy',
        'ted 2' => 'Comedy',
        'deadpool' => 'Comedy',
        'deadpool 2' => 'Comedy',
        'deadpool & wolverine' => 'Comedy',
        'friends' => 'Comedy',
        'the office' => 'Comedy',
        'seinfeld' => 'Comedy',
        'brooklyn nine-nine' => 'Comedy',
        'modern family' => 'Comedy',

        // Crime
        'the godfather' => 'Crime',
        'the godfather part ii' => 'Crime',
        'the godfather part iii' => 'Crime',
        'pulp fiction' => 'Crime',
        'goodfellas' => 'Crime',
        'the departed' => 'Crime',
        'breaking bad' => 'Crime',
        'better call saul' => 'Crime',
        'peaky blinders' => 'Crime',
        'the accountant' => 'Crime',
        'the irishman' => 'Crime',
        'scarface' => 'Crime',
        'casino' => 'Crime',

        // Mystery
        'knives out' => 'Mystery',
        'glass onion' => 'Mystery',
        'se7en' => 'Mystery',
        'zodiac' => 'Mystery',
        'shutter island' => 'Mystery',
        'prisoners' => 'Mystery',
        'sherlock holmes' => 'Mystery',
        'true detective' => 'Mystery',
        'the woman in cabin 10' => 'Mystery',

        // Drama
        'the shawshank redemption' => 'Drama',
        'forrest gump' => 'Drama',
        "schindler's list" => 'Drama',
        'fight club' => 'Drama',
        'the green mile' => 'Drama',
        'the prestige' => 'Drama',
        'whiplash' => 'Drama',
        'parasite' => 'Drama',
        'catch me if you can' => 'Drama',
        'a beautiful mind' => 'Drama',
        'the pianist' => 'Drama',
        'killers of the flower moon' => 'Drama',
        'succession' => 'Drama',
        'the crown' => 'Drama',

        // War & History
        'oppenheimer' => 'History',
        '1917' => 'War',
        'dunkirk' => 'War',
        'saving private ryan' => 'War',
        'the zone of interest' => 'History',
        'band of brothers' => 'War',
        'chernobyl' => 'Drama',

        // Fantasy
        'harry potter' => 'Fantasy',
        'the lord of the rings' => 'Fantasy',
        'the hobbit' => 'Fantasy',
        'fantastic beasts' => 'Fantasy',
        'chronicles of narnia' => 'Fantasy',
        'percy jackson' => 'Fantasy',
        'game of thrones' => 'Fantasy',
        'house of the dragon' => 'Fantasy',
        'the witcher' => 'Fantasy',
        'the rings of power' => 'Fantasy',
        'wonka' => 'Fantasy',
        'dungeons & dragons' => 'Fantasy',

        // Horror & Thriller
        'the shining' => 'Horror',
        'psycho' => 'Horror',
        'alien' => 'Horror',
        'the thing' => 'Horror',
        'halloween' => 'Horror',
        'a nightmare on elm street' => 'Horror',
        'scream' => 'Horror',
        'saw' => 'Horror',
        'the conjuring' => 'Horror',
        'insidious' => 'Horror',
        'hereditary' => 'Horror',
        'midsommar' => 'Horror',
        'get out' => 'Horror',
        'a quiet place' => 'Horror',
        'a quiet place day one' => 'Horror',
        'longlegs' => 'Horror',
        'smile' => 'Horror',
        'smile 2' => 'Horror',
        'alien romulus' => 'Horror',
        'stranger things' => 'Horror',
        'the last of us' => 'Horror',
        'the menu' => 'Horror',

        // Romance
        'titanic' => 'Romance',
        'la la land' => 'Romance',
        'the notebook' => 'Romance',
        'pride and prejudice' => 'Romance',
        'before sunrise' => 'Romance',
        'before sunset' => 'Romance',
        'before midnight' => 'Romance',
        'it ends with us' => 'Romance',
        'anyone but you' => 'Romance',

        // Science Fiction
        'interstellar' => 'Science Fiction',
        'inception' => 'Science Fiction',
        'the matrix' => 'Science Fiction',
        'blade runner' => 'Science Fiction',
        'blade runner 2049' => 'Science Fiction',
        '2001 a space odyssey' => 'Science Fiction',
        'star wars' => 'Science Fiction',
        'dune' => 'Science Fiction',
        'dune part two' => 'Science Fiction',
        'the martian' => 'Science Fiction',
        'arrival' => 'Science Fiction',
        'ex machina' => 'Science Fiction',
        'avatar' => 'Science Fiction',
        'avatar the way of water' => 'Science Fiction',
        'tenet' => 'Science Fiction',
        'the creator' => 'Science Fiction',
        'black mirror' => 'Science Fiction',
        'severance' => 'Science Fiction',
        'fallout' => 'Science Fiction',
        '3 body problem' => 'Science Fiction',

        'the wolf of wall street' => 'Crime',
        'houdini' => 'History',
        'up in the air' => 'Drama',
        'upgraded' => 'Romance',
        'pokemon detective pikachu' => 'Fantasy',
        'detective pikachu' => 'Fantasy',

        // Arabic
        'bahebek' => 'Arabic',
        'captain hema' => 'Arabic',
        'captain hima' => 'Arabic',
        'el badla' => 'Arabic',
        'omar and salma' => 'Arabic',
        'nour einy' => 'Arabic',
        'light of my eyes' => 'Arabic',
        'sayed el atefy' => 'Arabic',
        'romantic sayed' => 'Arabic',
        'tesbah ala kheir' => 'Arabic',
        'west beirut' => 'Arabic',
        'al fussool al arbaa' => 'Arabic',
        'bab al-hara' => 'Arabic',
        'al hayba' => 'Arabic',
        'maraya' => 'Arabic',
        'al ikhtiyar' => 'Arabic',
        'rashash' => 'Arabic',
        'kira wal jin' => 'Arabic',
        'dungeon halab' => 'Arabic',
        'fanya wa tatabadad' => 'Arabic',
        'decaying and vanishing' => 'Arabic',
        'habbit loulou' => 'Arabic',

        // Indian
        '3 idiots' => 'Indian',
        'dhoom' => 'Indian',
        'pk' => 'Indian',
        'bajrangi bhaijaan' => 'Indian',
        'dangal' => 'Indian',
        'housefull' => 'Indian',
        'mardaani' => 'Indian',
        'ra one' => 'Indian',
        'ra.one' => 'Indian',
        'dilwale' => 'Indian',
        'chennai express' => 'Indian',
        'pathaan' => 'Indian',
        'jawan' => 'Indian',
        'rrr' => 'Indian',
        'baahubali' => 'Indian',
        '102 not out' => 'Indian',
        'holiday a soldier is never off duty' => 'Indian',
    ];

    /**
     * Known franchise to canonical genre mapping.
     *
     * @var array<mixed>
     */
    protected array $franchiseGenreMap = [
        'Fast & Furious' => 'Action',
        'Fast and the Furious' => 'Action',
        'The Fast and the Furious' => 'Action',
        'Transformers' => 'Action',
        'Marvel Cinematic Universe' => 'Action',
        'Mission: Impossible' => 'Action',
        'James Bond 007' => 'Action',
        'John Wick' => 'Action',
        'Bad Boys' => 'Action',
        'Die Hard' => 'Action',
        'Pirates of the Caribbean' => 'Adventure',
        'Indiana Jones' => 'Adventure',
        'The Dark Knight' => 'Action',
        'Mad Max' => 'Action',
        'Bourne' => 'Action',
        '300' => 'Action',
        'Ip Man' => 'Action',
        'Kingsman' => 'Action',
        'Rambo' => 'Action',
        'The Expendables' => 'Action',
        'Mechanic' => 'Action',
        'Spider-Man' => 'Action',
        'Spider-Man (MCU)' => 'Action',

        // Animation Franchises
        'Toy Story' => 'Animation',
        'Shrek' => 'Animation',
        'Ice Age' => 'Animation',
        'Despicable Me' => 'Animation',
        'Kung Fu Panda' => 'Animation',
        'How to Train Your Dragon' => 'Animation',
        'Cars' => 'Animation',
        'Spider-Verse' => 'Animation',
        'Minions' => 'Animation',
        'Moana' => 'Animation',
        'The Bad Guys' => 'Animation',
        'The Garfield Movie' => 'Animation',
        'The Wild Robot' => 'Animation',
        'Hotel Transylvania' => 'Animation',
        'Inside Out' => 'Animation',
        'Finding Nemo' => 'Animation',
        'Madagascar' => 'Animation',
        'Puss in Boots' => 'Animation',
        'Demon Slayer - Kimetsu no Yaiba' => 'Animation',
        'Demon Slayer: Kimetsu no Yaiba' => 'Animation',
        'Tom and Jerry' => 'Animation',
        'The Smurfs' => 'Animation',
        'SpongeBob' => 'Animation',
        'Zootopia' => 'Animation',

        'The Hangover' => 'Comedy',

        'The Godfather' => 'Crime',
        'Knives Out' => 'Mystery',
        'Enola Holmes' => 'Mystery',
        'Now You See Me' => 'Crime',

        'Harry Potter' => 'Fantasy',
        'The Lord of the Rings' => 'Fantasy',
        'The Hobbit' => 'Fantasy',
        'Fantastic Beasts' => 'Fantasy',
        'The Chronicles of Narnia' => 'Fantasy',
        'Wonka' => 'Fantasy',
        'Ghostbusters' => 'Fantasy',

        'Saw' => 'Horror',
        'The Conjuring' => 'Horror',
        'Insidious' => 'Horror',
        'Scream' => 'Horror',
        'Halloween' => 'Horror',
        'A Quiet Place' => 'Horror',
        'Alien' => 'Horror',
        'Predator' => 'Horror',
        'The Shining' => 'Horror',
        'Sijjin' => 'Horror',
        'Talk to Me' => 'Horror',
        'The Backrooms' => 'Horror',
        'Backrooms' => 'Horror',
        'Ready or Not' => 'Horror',
        'Crawl' => 'Horror',
        'Don\'t Breathe' => 'Horror',
        'The Boy' => 'Horror',
        'Weapons' => 'Horror',
        'X' => 'Horror',

        'The Matrix' => 'Science Fiction',
        'Star Wars' => 'Science Fiction',
        'Star Trek' => 'Science Fiction',
        'Dune' => 'Science Fiction',
        'Back to the Future' => 'Science Fiction',
        'Planet of the Apes' => 'Science Fiction',
        'Men in Black' => 'Science Fiction',
        'Jurassic Park' => 'Science Fiction',
        'The Terminator' => 'Science Fiction',
        'The Hunger Games' => 'Science Fiction',
        'X-Men' => 'Science Fiction',

        'The Twilight Saga' => 'Romance',
        'Twilight' => 'Romance',
        'Fifty Shades' => 'Romance',
        '365 Days' => 'Romance',
        'The Kissing Booth' => 'Romance',

        'Unbreakable' => 'Thriller',
        'Ice Road' => 'Action',
        'Basic Instinct' => 'Thriller',

        'Minecraft Movie' => 'Family',
        'Sharkboy and Lavagirl' => 'Family',
        'Paddington' => 'Family',
        'Sonic the Hedgehog' => 'Family',
        'How to Train Your Dragon (Live-Action)' => 'Fantasy',
        'Lilo & Stitch (Live-Action)' => 'Fantasy',
        'Houdini' => 'History',

        'American Pie' => 'Comedy',
        'Daddy\'s Home' => 'Comedy',
        'Crazy Rich Asians' => 'Comedy',
        'Jackass' => 'Comedy',
        'Murder Mystery' => 'Comedy',
        'Ted' => 'Comedy',
        'My Spy' => 'Comedy',

        // Arabic Franchises
        'Omar and Salma' => 'Arabic',
        'Omar & Salma' => 'Arabic',

        // Indian Franchises
        'Dhoom' => 'Indian',
        'Housefull' => 'Indian',
        'Mardaani' => 'Indian',
        'Dabangg' => 'Indian',
        'Baby' => 'Indian',
        'Race' => 'Indian',
        'Raid' => 'Indian',
        'Tiger' => 'Indian',
        'Student of the Year' => 'Indian',
        'Taare Zameen Par' => 'Indian',
        '3 Idiots' => 'Indian',
        'Aashiqui' => 'Indian',
        'Goodachari' => 'Indian',
    ];

    /**
     * Resolve detailed multi-genre classification with scoring, source provenance, and review flag.
     *
     * @param  array<mixed>  $existingGenres
     * @param  array<string, mixed>  $parsed
     * @param  array<string, mixed>  $options
     * @return array{
     *     primary: string,
     *     joined: string,
     *     all: list<string>,
     *     genre_candidates: list<array{genre: string, score: int}>,
     *     source: string,
     *     confidence: 'high'|'medium'|'low',
     *     needs_review: bool,
     *     reason: string
     * }
     */
    public function classify(
        string $title,
        ?string $collection = null,
        array $existingGenres = [],
        array $parsed = [],
        array $options = []
    ): array {
        $priorityArabic = $options['priority_arabic'] ?? $this->readBooleanSetting('organizer_priority_arabic', true);
        $priorityIndian = $options['priority_indian'] ?? $this->readBooleanSetting('organizer_priority_indian', true);
        $priorityAnimation = $options['priority_animation'] ?? $this->readBooleanSetting('organizer_priority_animation', true);
        $fallbackGenre = $this->resolveConfiguredFallbackGenre(isset($options['fallback_genre']) ? (string) $options['fallback_genre'] : null);
        $metadataSource = trim((string) ($parsed['metadata_source'] ?? ($options['metadata_source'] ?? '')));

        $candidates = $this->scoreGenres($existingGenres, $title);
        $allScored = array_map(fn (array $item): string => $item['genre'], $candidates);
        $hasAuthoritativeMetadata = $candidates !== [];

        // Step 1A: Regional Dominance - Arabic
        if ($priorityArabic && $this->isArabic($title, $existingGenres, $parsed)) {
            $all = array_values(array_unique(array_merge(['Arabic'], $allScored)));
            $source = $metadataSource !== '' && $metadataSource !== 'none' ? $metadataSource : 'regional_arabic';

            return $this->buildClassificationResult(
                'Arabic',
                $all,
                $candidates !== [] ? $candidates : [['genre' => 'Arabic', 'score' => 150]],
                $source,
                'high',
                false,
                'Matched Arabic language, country of origin, or Unicode script.'
            );
        }

        // Step 1B: Regional Dominance - Indian
        if ($priorityIndian && $this->isIndian($title, $existingGenres, $parsed)) {
            $all = array_values(array_unique(array_merge(['Indian'], $allScored)));
            $source = $metadataSource !== '' && $metadataSource !== 'none' ? $metadataSource : 'regional_indian';

            return $this->buildClassificationResult(
                'Indian',
                $all,
                $candidates !== [] ? $candidates : [['genre' => 'Indian', 'score' => 150]],
                $source,
                'high',
                false,
                'Matched Indian language or country of origin.'
            );
        }

        // Step 1C: Format Dominance - Animation (checked BEFORE franchise inheritance so e.g. Transformers One -> Animation)
        if ($priorityAnimation && $this->isAnimation($title, $collection, $existingGenres, $parsed)) {
            $all = array_values(array_unique(array_merge(['Animation'], $allScored)));
            $source = $hasAuthoritativeMetadata
                ? ($metadataSource !== '' && $metadataSource !== 'none' ? $metadataSource : 'metadata')
                : 'curated_animation';

            return $this->buildClassificationResult(
                'Animation',
                $all,
                $candidates !== [] ? $candidates : [['genre' => 'Animation', 'score' => 140]],
                $source,
                $hasAuthoritativeMetadata ? 'high' : 'medium',
                false,
                'Matched Animation format priority.'
            );
        }

        // Step 2: Weighted Multi-Genre Scoring from Authoritative Metadata (DB / Offline Catalog / TMDb / OMDb)
        if ($candidates !== []) {
            $primary = $candidates[0]['genre'];
            $source = ($metadataSource !== '' && $metadataSource !== 'none') ? $metadataSource : 'metadata';

            return $this->buildClassificationResult(
                $primary,
                $allScored,
                $candidates,
                $source,
                'high',
                false,
                'Ranked using official genre billing order and specificity weight.'
            );
        }

        // Step 3: Parent Folder Canonical Genre Hint
        $folderHint = isset($parsed['parent_folder_genre']) ? trim((string) $parsed['parent_folder_genre']) : '';
        if ($folderHint !== '') {
            $canonHint = $this->normalizeToCanonicalNullable($folderHint);
            if ($canonHint !== null) {
                return $this->buildClassificationResult(
                    $canonHint,
                    [$canonHint],
                    [['genre' => $canonHint, 'score' => 90]],
                    'folder_hint',
                    'medium',
                    false,
                    "Inferred from parent folder '{$folderHint}'."
                );
            }
        }

        // Step 4: Known Franchise Inheritance (only when no authoritative metadata genres exist)
        if ($collection !== null && trim($collection) !== '') {
            $normColl = $this->cleanFranchiseName($collection);
            foreach ($this->franchiseGenreMap as $fName => $genre) {
                if (strcasecmp($normColl, $this->cleanFranchiseName($fName)) === 0) {
                    $canon = $this->normalizeToCanonicalNullable($genre) ?? $fallbackGenre;

                    return $this->buildClassificationResult(
                        $canon,
                        [$canon],
                        [['genre' => $canon, 'score' => 85]],
                        'franchise',
                        'medium',
                        false,
                        "Inherited from franchise collection '{$collection}'."
                    );
                }
            }
        }

        // Step 5: Exact Curated Offline Title Map (strict equality, plus multi-word franchise boundary >= 10 chars)
        $cleanTitle = strtolower(trim((string) preg_replace('/[^a-z0-9\s\.\-\'&]/i', ' ', $title)));
        $cleanTitle = trim((string) preg_replace('/\s+/', ' ', $cleanTitle));
        $alphaTitle = strtolower(trim((string) preg_replace('/[^a-z0-9\s]/i', '', $title)));

        foreach ($this->offlineTitleDb as $key => $genre) {
            $normKey = strtolower(trim((string) preg_replace('/[^a-z0-9\s]/i', '', $key)));
            if ($cleanTitle === $key || ($alphaTitle !== '' && $alphaTitle === $normKey)) {
                $canon = $this->normalizeToCanonicalNullable($genre) ?? $fallbackGenre;

                return $this->buildClassificationResult(
                    $canon,
                    [$canon],
                    [['genre' => $canon, 'score' => 80]],
                    'curated_map',
                    'medium',
                    false,
                    'Matched exact curated offline title entry.'
                );
            }

            if (strlen($normKey) >= 10 && str_contains($normKey, ' ') && str_starts_with($alphaTitle, $normKey.' ')) {
                $canon = $this->normalizeToCanonicalNullable($genre) ?? $fallbackGenre;

                return $this->buildClassificationResult(
                    $canon,
                    [$canon],
                    [['genre' => $canon, 'score' => 75]],
                    'curated_map',
                    'medium',
                    false,
                    "Matched multi-word curated franchise prefix '{$key}'."
                );
            }
        }

        // Step 6: Conservative Whole-Word Keyword Heuristics (high-signal keywords only)
        $heuristic = $this->classifyByKeywords($alphaTitle);
        if ($heuristic !== '') {
            $canon = $this->normalizeToCanonicalNullable($heuristic) ?? $fallbackGenre;

            return $this->buildClassificationResult(
                $canon,
                [$canon],
                [['genre' => $canon, 'score' => 60]],
                'keyword',
                'medium',
                false,
                'Matched unambiguous title keyword heuristic.'
            );
        }

        // Step 7: Honest Configurable Fallback (defaults to 'Uncategorized', flagged for review)
        return $this->buildClassificationResult(
            $fallbackGenre,
            [$fallbackGenre],
            [],
            'fallback',
            'low',
            true,
            'No genre metadata found offline or online; routed to fallback for review.'
        );
    }

    /**
     * Resolve the dominant physical genre for disk directory placement.
     *
     * @param  array<mixed>  $existingGenres
     * @param  array<mixed>  $parsed
     */
    public function resolveDominantGenre(
        string $title,
        ?string $collection = null,
        array $existingGenres = [],
        array $parsed = []
    ): string {
        return $this->classify($title, $collection, $existingGenres, $parsed)['primary'];
    }

    /**
     * Resolve genres with detailed breakdown for plans and UI.
     *
     * @param  array<mixed>  $existing
     * @param  array<string, mixed>  $parsed
     * @return array<string, mixed>
     */
    public function resolveGenres(string $title, ?string $collection = null, array $existing = [], array $parsed = []): array
    {
        return $this->classify($title, $collection, $existing, $parsed);
    }

    /**
     * Score canonical genres using official billing order plus specificity weights.
     *
     * @param  array<mixed>  $rawGenres
     * @return list<array{genre: string, score: int}>
     */
    public function scoreGenres(array $rawGenres, string $title = ''): array
    {
        $expanded = $this->expandCompoundGenres($rawGenres, $title);
        if ($expanded === []) {
            return [];
        }

        $positionWeights = [100, 70, 45];
        $highSpecificity = [
            'Horror', 'Science Fiction', 'Fantasy', 'Documentary', 'Western', 'War',
            'History', 'Music', 'Crime', 'Mystery', 'Comedy', 'Romance', 'Family',
        ];
        $mediumSpecificity = ['Thriller', 'Adventure', 'Action'];

        /** @var array<string, array{genre: string, score: int, first_idx: int}> $scored */
        $scored = [];

        foreach ($expanded as $idx => $raw) {
            $canon = $this->normalizeToCanonicalNullable($raw);
            if ($canon === null || $canon === self::FALLBACK_GENRE) {
                continue;
            }

            $posWeight = $positionWeights[$idx] ?? 20;
            $specBonus = match (true) {
                in_array($canon, $highSpecificity, true) => 35,
                in_array($canon, $mediumSpecificity, true) => 15,
                default => 0,
            };
            $score = $posWeight + $specBonus;

            if (! isset($scored[$canon]) || $score > $scored[$canon]['score']) {
                $scored[$canon] = [
                    'genre' => $canon,
                    'score' => $score,
                    'first_idx' => $scored[$canon]['first_idx'] ?? $idx,
                ];
            }
        }

        $list = array_values($scored);
        usort($list, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $a['first_idx'] <=> $b['first_idx'];
        });

        return array_map(
            static fn (array $item): array => ['genre' => $item['genre'], 'score' => $item['score']],
            $list
        );
    }

    /**
     * Expand TV Series compound genres (e.g. "Sci-Fi & Fantasy", "Action & Adventure", "War & Politics")
     * into individual canonical genres in primary-first order.
     *
     * @param  array<mixed>  $rawGenres
     * @return list<string>
     */
    public function expandCompoundGenres(array $rawGenres, string $title = ''): array
    {
        $titleLower = strtolower($title);
        $hasFantasyCue = (bool) preg_match('/\b(wizard|witch|dragon|magic|sorcer|throne|ring|elf|elves|narnia|fairy|curse|fantasy)\b/i', $titleLower);
        $hasPoliticsCue = (bool) preg_match('/\b(house|west wing|president|parliament|senate|politics|diplomat|crown)\b/i', $titleLower);

        $out = [];
        foreach ($rawGenres as $item) {
            $val = trim((string) $item);
            if ($val === '' || strtoupper($val) === 'N/A') {
                continue;
            }

            $lower = strtolower($val);
            if ($lower === 'sci-fi & fantasy' || $lower === 'science fiction & fantasy') {
                $out[] = $hasFantasyCue ? 'Fantasy' : 'Science Fiction';
                $out[] = $hasFantasyCue ? 'Science Fiction' : 'Fantasy';
            } elseif ($lower === 'action & adventure') {
                $out[] = 'Action';
                $out[] = 'Adventure';
            } elseif ($lower === 'war & politics') {
                $out[] = $hasPoliticsCue ? 'Drama' : 'War';
                $out[] = $hasPoliticsCue ? 'War' : 'Drama';
            } else {
                $out[] = $val;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $all
     * @param  list<array{genre: string, score: int}>  $candidates
     * @param  'high'|'medium'|'low'  $confidence
     * @return array{
     *     primary: string,
     *     joined: string,
     *     all: list<string>,
     *     genre_candidates: list<array{genre: string, score: int}>,
     *     source: string,
     *     confidence: 'high'|'medium'|'low',
     *     needs_review: bool,
     *     reason: string
     * }
     */
    protected function buildClassificationResult(
        string $primary,
        array $all,
        array $candidates,
        string $source,
        string $confidence,
        bool $needsReview,
        string $reason
    ): array {
        $all = array_values(array_unique($all));
        $joined = count($all) > 1 ? "{$all[0]} & {$all[1]}" : ($all[0] ?? $primary);

        return [
            'primary' => $primary,
            'joined' => $joined,
            'all' => $all,
            'genre_candidates' => $candidates,
            'source' => $source,
            'confidence' => $confidence,
            'needs_review' => $needsReview,
            'reason' => $reason,
        ];
    }

    protected function resolveConfiguredFallbackGenre(?string $override = null): string
    {
        if ($override !== null && trim($override) !== '') {
            $canon = $this->normalizeToCanonicalNullable($override);

            return $canon ?? self::FALLBACK_GENRE;
        }

        try {
            $configured = AppSetting::get('organizer_default_fallback_genre', self::FALLBACK_GENRE);
            if (is_string($configured) && trim($configured) !== '') {
                $canon = $this->normalizeToCanonicalNullable($configured);

                return $canon ?? self::FALLBACK_GENRE;
            }
        } catch (\Throwable) {
            // Fall back cleanly in isolated contexts without DB settings table
        }

        return self::FALLBACK_GENRE;
    }

    protected function readBooleanSetting(string $key, bool $default): bool
    {
        try {
            $val = AppSetting::get($key, $default ? '1' : '0');

            return ! in_array($val, ['0', 0, false, 'false', 'off'], true);
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * Map any genre string to official canonical TMDB / Media Hub genre, or Uncategorized when unknown.
     */
    public function normalizeToCanonical(string $rawGenre): string
    {
        return $this->normalizeToCanonicalNullable($rawGenre) ?? self::FALLBACK_GENRE;
    }

    /**
     * Map a raw genre string to an official canonical genre, or null when unrecognized.
     */
    public function normalizeToCanonicalNullable(string $rawGenre): ?string
    {
        $g = strtolower(trim($rawGenre));
        if ($g === '' || $g === 'n/a') {
            return null;
        }
        if ($g === 'uncategorized') {
            return self::FALLBACK_GENRE;
        }

        if (str_contains($g, 'arab')) {
            return 'Arabic';
        }
        if (str_contains($g, 'india') || str_contains($g, 'bolly')) {
            return 'Indian';
        }
        if (str_contains($g, 'anim') || str_contains($g, 'anime') || str_contains($g, 'cartoon')) {
            return 'Animation';
        }
        if (str_contains($g, 'comed') || str_contains($g, 'funny')) {
            return 'Comedy';
        }
        if (str_contains($g, 'tv movie') || str_contains($g, 'sport') || str_contains($g, 'soap') || str_contains($g, 'dram')) {
            return 'Drama';
        }
        if (str_contains($g, 'sci') || str_contains($g, 'science')) {
            return 'Science Fiction';
        }
        if (str_contains($g, 'fantas')) {
            return 'Fantasy';
        }
        if (str_contains($g, 'myster')) {
            return 'Mystery';
        }
        if (str_contains($g, 'crime') || str_contains($g, 'film-noir') || str_contains($g, 'gangster') || str_contains($g, 'detective')) {
            return 'Crime';
        }
        if (str_contains($g, 'horror') || str_contains($g, 'spooky')) {
            return 'Horror';
        }
        if (str_contains($g, 'thrill') || str_contains($g, 'suspense')) {
            return 'Thriller';
        }
        if (str_contains($g, 'biograph') || str_contains($g, 'hist')) {
            return 'History';
        }
        if (str_contains($g, 'war')) {
            return 'War';
        }
        if (str_contains($g, 'roman')) {
            return 'Romance';
        }
        if (str_contains($g, 'docu') || str_contains($g, 'news') || str_contains($g, 'talk') || str_contains($g, 'reality')) {
            return 'Documentary';
        }
        if (str_contains($g, 'family') || str_contains($g, 'kids')) {
            return 'Family';
        }
        if (str_contains($g, 'music')) {
            return 'Music';
        }
        if (str_contains($g, 'western')) {
            return 'Western';
        }
        if (str_contains($g, 'action')) {
            return 'Action';
        }
        if (str_contains($g, 'adventur')) {
            return 'Adventure';
        }

        return null;
    }

    /**
     * Check if item is of Arabic origin / language.
     *
     * @param  array<mixed>  $genres
     * @param  array<mixed>  $parsed
     */
    public function isArabic(string $title, array $genres = [], array $parsed = []): bool
    {
        if (preg_match('/\p{Arabic}/u', $title)) {
            return true;
        }

        $lang = strtolower((string) ($parsed['original_language'] ?? ($parsed['language'] ?? '')));
        if ($lang === 'ar' || $lang === 'arabic') {
            return true;
        }

        if (! empty($parsed['original_title']) && preg_match('/\p{Arabic}/u', (string) $parsed['original_title'])) {
            return true;
        }

        $country = strtoupper((string) ($parsed['origin_country'] ?? ''));
        if ($country !== '' && preg_match('/\b(EG|SA|SY|LB|AE|JO|IQ|KW|QA|OM|BH|YE|PS|SD|LY|TN|DZ|MA)\b/', $country) && $lang !== 'en') {
            return true;
        }

        foreach ($genres as $g) {
            if (stripos((string) $g, 'arab') !== false) {
                return true;
            }
        }

        $lowerTitle = str_replace('&', 'and', strtolower($title));
        $arabicKeywords = [
            'bahebek', 'captain hema', 'captain hima', 'el badla', 'omar and salma',
            'omar & salma', 'nour einy', 'sayed el atefy', 'romantic sayed',
            'tesbah ala kheir', 'west beirut', 'al fussool al arbaa', 'bab al-hara',
            'al hayba', 'maraya', 'al ikhtiyar', 'rashash', 'kira wal jin', 'dungeon halab',
            'fanya wa tatabadad', 'habbit loulou',
        ];

        foreach ($arabicKeywords as $kw) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/i', $lowerTitle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if item is of Indian / Bollywood origin / language.
     *
     * @param  array<mixed>  $genres
     * @param  array<mixed>  $parsed
     */
    public function isIndian(string $title, array $genres = [], array $parsed = []): bool
    {
        $lang = strtolower((string) ($parsed['original_language'] ?? ($parsed['language'] ?? '')));
        if (in_array($lang, ['hi', 'hindi', 'ta', 'tamil', 'te', 'telugu', 'ml', 'malayalam', 'kn', 'kannada', 'bn', 'bengali', 'pa', 'punjabi', 'mr', 'marathi', 'gu', 'gujarati'], true)) {
            return true;
        }

        $country = strtoupper((string) ($parsed['origin_country'] ?? ''));
        if ($country !== '' && preg_match('/\bIN\b/', $country) && ! in_array($lang, ['en', 'es', 'ar'], true)) {
            return true;
        }

        foreach ($genres as $g) {
            if (stripos((string) $g, 'india') !== false || stripos((string) $g, 'bolly') !== false) {
                return true;
            }
        }

        $lowerTitle = strtolower($title);
        $indianKeywords = [
            '3 idiots', 'dhoom', 'bajrangi bhaijaan', 'dangal', 'housefull', 'mardaani',
            'ra one', 'ra.one', 'dilwale', 'chennai express', 'pathaan', 'jawan', 'rrr', 'baahubali',
            'aashiqui', 'ae dil hai mushkil', 'bang bang', 'bbuddah', 'bhooth bangla', 'dabangg',
            'dunki', 'gabbar', 'ghajini', 'goodachari', 'hichki',
            'holiday a soldier', '102 not out', 'jab harry met sejal', 'jab tak hai jaan', 'mission mangal',
            'naam shabana', 'pyaar impossible', 'rab ne bana di jodi', 'race 3', 'raid 2',
            'secret superstar', 'sitaare zameen par', 'student of the year', 'super 30', 'the white tiger',
            'the zoya factor', 'tiger zinda hai', 'tu yaa main',
        ];

        foreach ($indianKeywords as $kw) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/i', $lowerTitle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if item is Animation / Anime / Cartoon.
     *
     * @param  array<mixed>  $genres
     * @param  array<mixed>  $parsed
     */
    public function isAnimation(string $title, ?string $collection = null, array $genres = [], array $parsed = []): bool
    {
        $cleanT = strtolower($title);
        $coll = strtolower($collection ?? '');

        // 1. Explicit Exclusions (Live Action films or Miniseries)
        if (str_contains($cleanT, 'detective pikachu')) {
            return false;
        }
        if (str_contains($cleanT, 'up in the air')) {
            return false;
        }
        if (str_contains($cleanT, 'upgraded')) {
            return false;
        }
        if (str_contains($cleanT, 'houdini')) {
            return false;
        }
        if (str_contains($coll, 'live-action') || str_contains($cleanT, 'live-action')) {
            return false;
        }

        // 2. Existing genre verification
        foreach ($genres as $g) {
            if ($this->isAnimationGenreName($g)) {
                return true;
            }
        }

        $combined = strtolower("{$title} ".($collection ?? ''));

        // Known animation studios or tags
        if (preg_match('/\b(pixar|dreamworks animation|illumination|walt disney animation|studio ghibli|ghibli|anime|cartoon|animated)\b/i', $combined)) {
            return true;
        }

        // Short single-word titles that must match title closely
        $exactTitles = ['up', 'sing', 'soul', 'wish', 'cars', 'trolls', 'luck', 'vivo', 'flow', 'coco'];
        $cleanTitleOnly = strtolower(trim(preg_replace('/[^a-z0-9\s]/i', '', $title)));
        foreach ($exactTitles as $et) {
            if ($cleanTitleOnly === $et || preg_match('/^'.$et.'(?:\s+\d+|\s+two|\s+three)?$/i', $cleanTitleOnly)) {
                return true;
            }
        }

        // Specific handling for Frozen (exclude Ghostbusters: Frozen Empire)
        if (preg_match('/\bfrozen(?:\s+ii|\s+2)?\b/i', $title) && ! str_contains($combined, 'ghostbuster')) {
            return true;
        }

        // Known animated franchises / multi-word keywords
        $animatedKeywords = [
            'despicable me', 'minions', 'kung fu panda', 'moana', 'the bad guys', 'garfield',
            'the garfield movie', 'hoppers', 'the twits', 'the wild robot', 'toy story', 'shrek',
            'ice age', 'how to train your dragon', 'spider-verse', 'spider-man into the spider-verse',
            'spider-man across the spider-verse', 'inside out', 'zootopia', 'finding nemo',
            'finding dory', 'the lion king', 'spirited away', 'coco', 'wall-e', 'ratatouille',
            'madagascar', 'puss in boots', 'the boss baby', 'hotel transylvania',
            'elemental', 'elio', 'encanto', 'turning red', 'lightyear',
            'spongebob', 'tom and jerry', 'the super mario', 'chicken run', 'chickenhare',
            'cloudy with a chance of meatballs', 'demon slayer', 'dragonkeeper', 'fireheart',
            'moonbound', 'orion and the dark', 'paws of fury',
            'rons gone wrong', 'ruby gillman', 'rumble', 'spellbound', 'the addams family animated',
            'the mitchells vs the machines', 'the sea beast', 'the smurfs', 'the tigers apprentice',
            'thelma the unicorn', 'transformers one', 'arcane',
        ];

        foreach ($animatedKeywords as $kw) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/i', $combined)) {
                return true;
            }
        }

        return false;
    }

    protected function isAnimationGenreName(string $raw): bool
    {
        $g = strtolower(trim($raw));

        return str_contains($g, 'anim') || str_contains($g, 'anime') || str_contains($g, 'cartoon');
    }

    public function cleanFranchiseName(string $name): string
    {
        return trim(preg_replace('/\b(collection|trilogy|saga|anthology|boxset)\b/i', '', $name));
    }

    /**
     * @return array<mixed>
     */
    public function getFranchiseGenreMap(): array
    {
        return $this->franchiseGenreMap;
    }

    protected function classifyByKeywords(string $clean): string
    {
        if (preg_match('/\b(animation|animated|anime|cartoon|pokemon|naruto|one piece|dragon ball|pixar|disney)\b/i', $clean)) {
            return 'Animation';
        }
        if (preg_match('/\b(zombie|ghost|demon|haunted|slasher|paranormal|dracula|vampire)\b/i', $clean)) {
            return 'Horror';
        }
        if (preg_match('/\b(space|alien|galaxy|cyberpunk|apocalypse|star wars|time travel)\b/i', $clean)) {
            return 'Science Fiction';
        }
        if (preg_match('/\b(wizard|dragon|witch|sorcerer|sorceress)\b/i', $clean)) {
            return 'Fantasy';
        }
        if (preg_match('/\b(murder|detective|heist|gangster|mafia|investigation)\b/i', $clean)) {
            return 'Crime';
        }
        if (preg_match('/\b(comedy|parody|spoof)\b/i', $clean)) {
            return 'Comedy';
        }
        if (preg_match('/\b(biography|biopic|true story|documentary)\b/i', $clean)) {
            return 'History';
        }

        return '';
    }
}
