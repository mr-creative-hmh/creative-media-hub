<?php

namespace App\Services\Metadata;

use App\Models\AppSetting;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Series;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

class OfflineCatalogService
{
    protected string $databasePath;

    protected ?PDO $pdo = null;

    protected bool $schemaInitialized = false;

    public function __construct(?string $databasePath = null)
    {
        $this->databasePath = $databasePath ?? storage_path('app/metadata-index/offline_catalog.sqlite');
    }

    public function __destruct()
    {
        $this->close();
    }

    public function getDatabasePath(): string
    {
        return $this->databasePath;
    }

    public function close(): void
    {
        $this->pdo = null;
        $this->schemaInitialized = false;
    }

    public function connection(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $dir = dirname($this->databasePath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $pdo = new PDO('sqlite:'.$this->databasePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
        $pdo->exec('PRAGMA temp_store = MEMORY;');
        $pdo->exec('PRAGMA foreign_keys = ON;');

        $this->pdo = $pdo;
        $this->ensureSchema();

        return $this->pdo;
    }

    public function ensureSchema(): void
    {
        if ($this->schemaInitialized || ! ($this->pdo instanceof PDO)) {
            if (! ($this->pdo instanceof PDO)) {
                $this->connection();

                return;
            }
        }

        $pdo = $this->pdo;
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS catalog_collections (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tmdb_collection_id INTEGER UNIQUE,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                poster_path TEXT,
                updated_at INTEGER NOT NULL
            );

            CREATE TABLE IF NOT EXISTS catalog_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                media_type TEXT NOT NULL,
                imdb_id TEXT,
                tmdb_id INTEGER,
                title TEXT NOT NULL,
                original_title TEXT,
                title_ar TEXT,
                slug TEXT NOT NULL,
                original_slug TEXT,
                release_year INTEGER,
                end_year INTEGER,
                original_language TEXT,
                origin_country TEXT,
                genres TEXT NOT NULL DEFAULT '',
                collection_id INTEGER REFERENCES catalog_collections(id) ON DELETE SET NULL,
                rating REAL,
                popularity REAL NOT NULL DEFAULT 0,
                is_pinned INTEGER NOT NULL DEFAULT 0,
                source TEXT NOT NULL DEFAULT 'imdb',
                updated_at INTEGER NOT NULL
            );

            CREATE UNIQUE INDEX IF NOT EXISTS idx_titles_imdb_unique
                ON catalog_titles(imdb_id)
                WHERE imdb_id IS NOT NULL AND imdb_id != '';

            CREATE UNIQUE INDEX IF NOT EXISTS idx_titles_type_tmdb_unique
                ON catalog_titles(media_type, tmdb_id)
                WHERE tmdb_id IS NOT NULL;

            CREATE INDEX IF NOT EXISTS idx_titles_type_slug_year
                ON catalog_titles(media_type, slug, release_year);

            CREATE INDEX IF NOT EXISTS idx_titles_type_orig_slug_year
                ON catalog_titles(media_type, original_slug, release_year);

            CREATE INDEX IF NOT EXISTS idx_titles_pinned
                ON catalog_titles(is_pinned);

            CREATE TABLE IF NOT EXISTS catalog_aliases (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                catalog_title_id INTEGER NOT NULL REFERENCES catalog_titles(id) ON DELETE CASCADE,
                media_type TEXT NOT NULL,
                alias_slug TEXT NOT NULL,
                UNIQUE(catalog_title_id, alias_slug)
            );

            CREATE INDEX IF NOT EXISTS idx_aliases_lookup
                ON catalog_aliases(media_type, alias_slug);

            CREATE TABLE IF NOT EXISTS catalog_meta (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            );
        SQL);

        $this->schemaInitialized = true;
    }

    public static function normalizeSlug(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        // Remove common trailing year/release brackets before slugifying
        $cleaned = preg_replace('/[\(\[].*?[\)\]]/', ' ', $trimmed) ?? $trimmed;
        $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
        if ($cleaned === '') {
            $cleaned = $trimmed;
        }

        $ascii = Str::slug($cleaned);
        if ($ascii !== '') {
            return $ascii;
        }

        // Fallback for non-Latin scripts such as Arabic or Japanese when ASCII transliteration is empty
        $unicode = preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($cleaned));

        return trim((string) $unicode, '-');
    }

    /**
     * @return ?array<string, mixed>
     */
    public function lookupMovie(
        string $title,
        ?int $year = null,
        ?int $tmdbId = null,
        ?string $imdbId = null,
        ?string $filenameStem = null
    ): ?array {
        return $this->lookup('m', $title, $year, $tmdbId, $imdbId, $filenameStem);
    }

    /**
     * @return ?array<string, mixed>
     */
    public function lookupSeries(
        string $title,
        ?int $year = null,
        ?int $tmdbId = null,
        ?string $imdbId = null,
        ?string $filenameStem = null
    ): ?array {
        return $this->lookup('s', $title, $year, $tmdbId, $imdbId, $filenameStem);
    }

    /**
     * @return ?array<string, mixed>
     */
    protected function lookup(
        string $typeCode,
        string $title,
        ?int $year,
        ?int $tmdbId,
        ?string $imdbId,
        ?string $filenameStem
    ): ?array {
        if (! is_file($this->databasePath)) {
            return null;
        }

        $pdo = $this->connection();
        $slug = self::normalizeSlug($title);
        $stemSlug = $filenameStem !== null ? self::normalizeSlug($filenameStem) : '';
        $cleanImdb = $this->normalizeImdbId($imdbId);

        $baseSelect = <<<'SQL'
            SELECT
                t.*,
                c.name AS collection_name,
                c.tmdb_collection_id AS tmdb_collection_id,
                c.poster_path AS collection_poster
            FROM catalog_titles t
            LEFT JOIN catalog_collections c ON c.id = t.collection_id
        SQL;

        // 1. Pinned manual overrides & filename aliases ALWAYS take first precedence
        $pinnedSlugs = array_values(array_unique(array_filter([$stemSlug, $slug])));
        foreach ($pinnedSlugs as $pSlug) {
            $stmt = $pdo->prepare(
                $baseSelect.' WHERE t.media_type = :type AND t.is_pinned = 1 AND (t.slug = :slug OR t.original_slug = :orig_slug OR EXISTS (SELECT 1 FROM catalog_aliases a WHERE a.catalog_title_id = t.id AND a.media_type = :atype AND a.alias_slug = :aslug)) ORDER BY t.popularity DESC LIMIT 1'
            );
            $stmt->execute([
                ':type' => $typeCode,
                ':slug' => $pSlug,
                ':orig_slug' => $pSlug,
                ':atype' => $typeCode,
                ':aslug' => $pSlug,
            ]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $this->formatLookupRow($row);
            }
        }

        // 2. Exact external IDs
        if ($tmdbId !== null && $tmdbId > 0) {
            $stmt = $pdo->prepare($baseSelect.' WHERE t.media_type = :type AND t.tmdb_id = :tmdb_id LIMIT 1');
            $stmt->execute([':type' => $typeCode, ':tmdb_id' => $tmdbId]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $this->formatLookupRow($row);
            }
        }

        if ($cleanImdb !== null) {
            $stmt = $pdo->prepare($baseSelect.' WHERE t.media_type = :type AND t.imdb_id = :imdb_id LIMIT 1');
            $stmt->execute([':type' => $typeCode, ':imdb_id' => $cleanImdb]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $this->formatLookupRow($row);
            }
        }

        // 3. Slug / Original Slug / Alias matching with +-1 year tolerance
        if ($year !== null && $year > 1880) {
            foreach (['t.slug', 't.original_slug'] as $col) {
                if ($slug === '') {
                    continue;
                }
                $stmt = $pdo->prepare(
                    $baseSelect." WHERE t.media_type = :type AND {$col} = :slug AND t.release_year BETWEEN :y_min AND :y_max ORDER BY t.is_pinned DESC, ABS(COALESCE(t.release_year, 0) - :y_target) ASC, t.popularity DESC LIMIT 1"
                );
                $stmt->execute([
                    ':type' => $typeCode,
                    ':slug' => $slug,
                    ':y_min' => $year - 1,
                    ':y_max' => $year + 1,
                    ':y_target' => $year,
                ]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    return $this->formatLookupRow($row);
                }
            }

            foreach (array_values(array_unique(array_filter([$slug, $stemSlug]))) as $aSlug) {
                $stmt = $pdo->prepare(
                    $baseSelect.' INNER JOIN catalog_aliases a ON a.catalog_title_id = t.id WHERE a.media_type = :type AND a.alias_slug = :slug AND (t.release_year IS NULL OR t.release_year BETWEEN :y_min AND :y_max) ORDER BY t.is_pinned DESC, ABS(COALESCE(t.release_year, :y_target) - :y_target2) ASC, t.popularity DESC LIMIT 1'
                );
                $stmt->execute([
                    ':type' => $typeCode,
                    ':slug' => $aSlug,
                    ':y_min' => $year - 1,
                    ':y_max' => $year + 1,
                    ':y_target' => $year,
                    ':y_target2' => $year,
                ]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    return $this->formatLookupRow($row);
                }
            }
        }

        // 4. Year-agnostic slug / original_slug / alias match ordered by pinned + popularity
        if ($slug !== '') {
            foreach (['t.slug', 't.original_slug'] as $col) {
                $stmt = $pdo->prepare(
                    $baseSelect." WHERE t.media_type = :type AND {$col} = :slug ORDER BY t.is_pinned DESC, t.popularity DESC LIMIT 1"
                );
                $stmt->execute([':type' => $typeCode, ':slug' => $slug]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    return $this->formatLookupRow($row);
                }
            }
        }

        foreach (array_values(array_unique(array_filter([$slug, $stemSlug]))) as $aSlug) {
            $stmt = $pdo->prepare(
                $baseSelect.' INNER JOIN catalog_aliases a ON a.catalog_title_id = t.id WHERE a.media_type = :type AND a.alias_slug = :slug ORDER BY t.is_pinned DESC, t.popularity DESC LIMIT 1'
            );
            $stmt->execute([':type' => $typeCode, ':slug' => $aSlug]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $this->formatLookupRow($row);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function formatLookupRow(array $row): array
    {
        $genresRaw = trim((string) ($row['genres'] ?? ''));
        $genres = $genresRaw !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $genresRaw)), fn (string $g): bool => $g !== '' && strtoupper($g) !== 'N/A'))
            : [];

        return [
            'id' => (int) $row['id'],
            'media_type' => $row['media_type'] === 's' ? 'series' : 'movie',
            'imdb_id' => $row['imdb_id'] ?: null,
            'tmdb_id' => $row['tmdb_id'] !== null ? (int) $row['tmdb_id'] : null,
            'title' => (string) $row['title'],
            'original_title' => $row['original_title'] ?: null,
            'title_ar' => $row['title_ar'] ?: null,
            'release_year' => $row['release_year'] !== null ? (int) $row['release_year'] : null,
            'end_year' => $row['end_year'] !== null ? (int) $row['end_year'] : null,
            'original_language' => $row['original_language'] ?: null,
            'origin_country' => $row['origin_country'] ?: null,
            'genres' => $genres,
            'collection_id' => $row['tmdb_collection_id'] !== null ? (int) $row['tmdb_collection_id'] : null,
            'collection_name' => $row['collection_name'] ?: null,
            'collection_poster' => $row['collection_poster'] ?: null,
            'rating' => $row['rating'] !== null ? (float) $row['rating'] : null,
            'popularity' => (float) ($row['popularity'] ?? 0),
            'is_pinned' => ((int) ($row['is_pinned'] ?? 0)) === 1,
            'source' => (string) ($row['source'] ?? 'imdb'),
        ];
    }

    public function upsertCollection(string $name, ?int $tmdbCollectionId = null, ?string $posterPath = null): int
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new RuntimeException('Collection name cannot be empty.');
        }

        $pdo = $this->connection();
        $slug = self::normalizeSlug($cleanName) ?: 'col-'.md5($cleanName);
        $now = time();

        if ($tmdbCollectionId !== null && $tmdbCollectionId > 0) {
            $stmt = $pdo->prepare('SELECT id, poster_path FROM catalog_collections WHERE tmdb_collection_id = :tid LIMIT 1');
            $stmt->execute([':tid' => $tmdbCollectionId]);
            $existing = $stmt->fetch();
            if (is_array($existing)) {
                $upd = $pdo->prepare('UPDATE catalog_collections SET name = :name, poster_path = COALESCE(:poster, poster_path), updated_at = :now WHERE id = :id');
                $upd->execute([
                    ':name' => $cleanName,
                    ':poster' => $posterPath,
                    ':now' => $now,
                    ':id' => (int) $existing['id'],
                ]);

                return (int) $existing['id'];
            }
        }

        $stmt = $pdo->prepare('SELECT id FROM catalog_collections WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        $existing = $stmt->fetch();
        if (is_array($existing)) {
            $upd = $pdo->prepare('UPDATE catalog_collections SET tmdb_collection_id = COALESCE(tmdb_collection_id, :tid), name = :name, poster_path = COALESCE(:poster, poster_path), updated_at = :now WHERE id = :id');
            $upd->execute([
                ':tid' => ($tmdbCollectionId !== null && $tmdbCollectionId > 0) ? $tmdbCollectionId : null,
                ':name' => $cleanName,
                ':poster' => $posterPath,
                ':now' => $now,
                ':id' => (int) $existing['id'],
            ]);

            return (int) $existing['id'];
        }

        $ins = $pdo->prepare('INSERT INTO catalog_collections (tmdb_collection_id, name, slug, poster_path, updated_at) VALUES (:tid, :name, :slug, :poster, :now)');
        $ins->execute([
            ':tid' => ($tmdbCollectionId !== null && $tmdbCollectionId > 0) ? $tmdbCollectionId : null,
            ':name' => $cleanName,
            ':slug' => $slug,
            ':poster' => $posterPath,
            ':now' => $now,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pinManualMatch(array $data): int
    {
        $data['is_pinned'] = true;
        $data['source'] = $data['source'] ?? 'local_manual';

        return $this->upsertTitle($data, false);
    }

    /**
     * Upsert a movie or series record into offline_catalog.sqlite while optionally preserving pinned manual overrides.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertTitle(array $data, bool $respectPinned = true): int
    {
        $pdo = $this->connection();
        $typeRaw = strtolower((string) ($data['media_type'] ?? 'm'));
        $typeCode = in_array($typeRaw, ['s', 'series', 'tv', 'tvseries', 'tvminiseries'], true) ? 's' : 'm';

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException('Catalog title cannot be empty.');
        }

        $originalTitle = isset($data['original_title']) && trim((string) $data['original_title']) !== ''
            ? trim((string) $data['original_title'])
            : null;
        $titleAr = isset($data['title_ar']) && trim((string) $data['title_ar']) !== ''
            ? trim((string) $data['title_ar'])
            : null;

        $slug = self::normalizeSlug($title);
        if ($slug === '' && $originalTitle !== null) {
            $slug = self::normalizeSlug($originalTitle);
        }
        if ($slug === '') {
            $slug = 'title-'.md5($title);
        }

        $origSlug = $originalTitle !== null ? self::normalizeSlug($originalTitle) : null;
        if ($origSlug === '' || $origSlug === $slug) {
            $origSlug = null;
        }

        $imdbId = $this->normalizeImdbId(isset($data['imdb_id']) ? (string) $data['imdb_id'] : null);
        $tmdbId = isset($data['tmdb_id']) && (int) $data['tmdb_id'] > 0 ? (int) $data['tmdb_id'] : null;
        $releaseYear = isset($data['release_year']) && (int) $data['release_year'] > 1880 ? (int) $data['release_year'] : null;
        $endYear = isset($data['end_year']) && (int) $data['end_year'] > 1880 ? (int) $data['end_year'] : null;
        $origLang = isset($data['original_language']) && trim((string) $data['original_language']) !== ''
            ? strtolower(substr(trim((string) $data['original_language']), 0, 5))
            : null;
        $originCountry = isset($data['origin_country']) && trim((string) $data['origin_country']) !== ''
            ? strtoupper(substr(trim((string) $data['origin_country']), 0, 4))
            : null;

        $genresCsv = $this->normalizeGenresCsv($data['genres'] ?? []);
        $rating = isset($data['rating']) && is_numeric($data['rating']) ? round((float) $data['rating'], 2) : null;
        $popularity = isset($data['popularity']) && is_numeric($data['popularity']) ? round((float) $data['popularity'], 2) : 0.0;
        $incomingPinned = ! empty($data['is_pinned']);
        $source = (string) ($data['source'] ?? 'imdb');

        $collectionId = null;
        if (! empty($data['collection_name'])) {
            $tmdbColId = isset($data['collection_id']) && is_numeric($data['collection_id']) ? (int) $data['collection_id'] : null;
            $collectionId = $this->upsertCollection((string) $data['collection_name'], $tmdbColId, $data['collection_poster'] ?? null);
        }

        $existing = $this->findExistingRow($typeCode, $imdbId, $tmdbId, $slug, $releaseYear);
        $now = time();

        if (is_array($existing)) {
            $existingId = (int) $existing['id'];
            $isExistingPinned = ((int) $existing['is_pinned']) === 1;

            // Avoid colliding on unique external IDs held by another row
            $safeImdb = $imdbId !== null && $this->isExternalIdAvailable('imdb_id', $imdbId, $typeCode, $existingId) ? $imdbId : null;
            $safeTmdb = $tmdbId !== null && $this->isExternalIdAvailable('tmdb_id', $tmdbId, $typeCode, $existingId) ? $tmdbId : null;

            if ($isExistingPinned && $respectPinned && ! $incomingPinned) {
                // Respect manual pin: NEVER overwrite title, genres, language, country, collection, or source.
                $upd = $pdo->prepare(<<<'SQL'
                    UPDATE catalog_titles SET
                        imdb_id = COALESCE(imdb_id, :imdb_id),
                        tmdb_id = COALESCE(tmdb_id, :tmdb_id),
                        end_year = COALESCE(end_year, :end_year),
                        rating = COALESCE(rating, :rating),
                        popularity = CASE WHEN popularity < :popularity THEN :popularity2 ELSE popularity END,
                        updated_at = :now
                    WHERE id = :id
                SQL);
                $upd->execute([
                    ':imdb_id' => $safeImdb,
                    ':tmdb_id' => $safeTmdb,
                    ':end_year' => $endYear,
                    ':rating' => $rating,
                    ':popularity' => $popularity,
                    ':popularity2' => $popularity,
                    ':now' => $now,
                    ':id' => $existingId,
                ]);
            } else {
                $upd = $pdo->prepare(<<<'SQL'
                    UPDATE catalog_titles SET
                        imdb_id = COALESCE(imdb_id, :imdb_id),
                        tmdb_id = COALESCE(tmdb_id, :tmdb_id),
                        title = :title,
                        original_title = COALESCE(:orig_title, original_title),
                        title_ar = COALESCE(:title_ar, title_ar),
                        slug = :slug,
                        original_slug = COALESCE(:orig_slug, original_slug),
                        release_year = COALESCE(:release_year, release_year),
                        end_year = COALESCE(:end_year, end_year),
                        original_language = COALESCE(:orig_lang, original_language),
                        origin_country = COALESCE(:origin_country, origin_country),
                        genres = CASE WHEN :genres != '' THEN :genres2 ELSE genres END,
                        collection_id = COALESCE(:collection_id, collection_id),
                        rating = COALESCE(:rating, rating),
                        popularity = CASE WHEN popularity < :popularity THEN :popularity2 ELSE popularity END,
                        is_pinned = CASE WHEN :incoming_pinned = 1 THEN 1 ELSE is_pinned END,
                        source = CASE WHEN is_pinned = 1 AND :incoming_pinned2 = 0 THEN source ELSE :source END,
                        updated_at = :now
                    WHERE id = :id
                SQL);
                $upd->execute([
                    ':imdb_id' => $safeImdb,
                    ':tmdb_id' => $safeTmdb,
                    ':title' => $title,
                    ':orig_title' => $originalTitle,
                    ':title_ar' => $titleAr,
                    ':slug' => $slug,
                    ':orig_slug' => $origSlug,
                    ':release_year' => $releaseYear,
                    ':end_year' => $endYear,
                    ':orig_lang' => $origLang,
                    ':origin_country' => $originCountry,
                    ':genres' => $genresCsv,
                    ':genres2' => $genresCsv,
                    ':collection_id' => $collectionId,
                    ':rating' => $rating,
                    ':popularity' => $popularity,
                    ':popularity2' => $popularity,
                    ':incoming_pinned' => $incomingPinned ? 1 : 0,
                    ':incoming_pinned2' => $incomingPinned ? 1 : 0,
                    ':source' => $source,
                    ':now' => $now,
                    ':id' => $existingId,
                ]);
            }

            $this->syncAliases($existingId, $typeCode, array_merge(
                [$title, $originalTitle, $titleAr],
                is_array($data['aliases'] ?? null) ? $data['aliases'] : []
            ));

            return $existingId;
        }

        $safeImdb = $imdbId !== null && $this->isExternalIdAvailable('imdb_id', $imdbId, $typeCode, null) ? $imdbId : null;
        $safeTmdb = $tmdbId !== null && $this->isExternalIdAvailable('tmdb_id', $tmdbId, $typeCode, null) ? $tmdbId : null;

        $ins = $pdo->prepare(<<<'SQL'
            INSERT INTO catalog_titles (
                media_type, imdb_id, tmdb_id, title, original_title, title_ar,
                slug, original_slug, release_year, end_year,
                original_language, origin_country, genres, collection_id,
                rating, popularity, is_pinned, source, updated_at
            ) VALUES (
                :type, :imdb_id, :tmdb_id, :title, :orig_title, :title_ar,
                :slug, :orig_slug, :release_year, :end_year,
                :orig_lang, :origin_country, :genres, :collection_id,
                :rating, :popularity, :is_pinned, :source, :now
            )
        SQL);
        $ins->execute([
            ':type' => $typeCode,
            ':imdb_id' => $safeImdb,
            ':tmdb_id' => $safeTmdb,
            ':title' => $title,
            ':orig_title' => $originalTitle,
            ':title_ar' => $titleAr,
            ':slug' => $slug,
            ':orig_slug' => $origSlug,
            ':release_year' => $releaseYear,
            ':end_year' => $endYear,
            ':orig_lang' => $origLang,
            ':origin_country' => $originCountry,
            ':genres' => $genresCsv,
            ':collection_id' => $collectionId,
            ':rating' => $rating,
            ':popularity' => $popularity,
            ':is_pinned' => $incomingPinned ? 1 : 0,
            ':source' => $source,
            ':now' => $now,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $this->syncAliases($newId, $typeCode, array_merge(
            [$title, $originalTitle, $titleAr],
            is_array($data['aliases'] ?? null) ? $data['aliases'] : []
        ));

        return $newId;
    }

    /**
     * Stream IMDb non-commercial public TSV / .tsv.gz datasets into offline_catalog.sqlite in chunked transactions.
     *
     * @return array{imported: int, updated: int, skipped_votes: int, skipped_pinned: int}
     */
    public function importImdbDatasets(
        string $basicsPath,
        ?string $ratingsPath = null,
        int $minVotes = 200,
        ?callable $progressCallback = null
    ): array {
        if (! is_file($basicsPath)) {
            throw new RuntimeException("IMDb basics dataset file not found: {$basicsPath}");
        }

        $pdo = $this->connection();

        // 1. Load qualifying ratings (numVotes >= minVotes) into a compact lookup array
        /** @var array<string, array{rating: float, votes: int}> $ratingsMap */
        $ratingsMap = [];
        if ($ratingsPath !== null && is_file($ratingsPath)) {
            $rHandle = @gzopen($ratingsPath, 'rb');
            if ($rHandle === false) {
                throw new RuntimeException("Unable to open IMDb ratings dataset: {$ratingsPath}");
            }
            try {
                // Skip header line
                gzgets($rHandle);
                while (! gzeof($rHandle)) {
                    $line = gzgets($rHandle);
                    if ($line === false) {
                        break;
                    }
                    $parts = explode("\t", rtrim($line, "\r\n"));
                    if (count($parts) < 3) {
                        continue;
                    }
                    $votes = (int) $parts[2];
                    if ($votes < $minVotes) {
                        continue;
                    }
                    $ratingsMap[$parts[0]] = [
                        'rating' => (float) $parts[1],
                        'votes' => $votes,
                    ];
                }
            } finally {
                gzclose($rHandle);
            }
        }

        // 2. Stream title.basics in 5,000-row transactions
        $bHandle = @gzopen($basicsPath, 'rb');
        if ($bHandle === false) {
            throw new RuntimeException("Unable to open IMDb basics dataset: {$basicsPath}");
        }

        $imported = 0;
        $updated = 0;
        $skippedVotes = 0;
        $skippedPinned = 0;
        $processedInTx = 0;
        $now = time();

        $allowedTypes = [
            'movie' => 'm',
            'tvMovie' => 'm',
            'tvSeries' => 's',
            'tvMiniSeries' => 's',
        ];

        $findByImdb = $pdo->prepare('SELECT id, is_pinned FROM catalog_titles WHERE imdb_id = :imdb LIMIT 1');
        $findPinnedBySlugYear = $pdo->prepare('SELECT id FROM catalog_titles WHERE media_type = :type AND slug = :slug AND release_year = :year AND is_pinned = 1 LIMIT 1');
        $updateExisting = $pdo->prepare(<<<'SQL'
            UPDATE catalog_titles SET
                title = :title,
                original_title = COALESCE(:orig_title, original_title),
                slug = :slug,
                original_slug = COALESCE(:orig_slug, original_slug),
                release_year = COALESCE(:release_year, release_year),
                end_year = COALESCE(:end_year, end_year),
                genres = CASE WHEN :genres != '' THEN :genres2 ELSE genres END,
                rating = COALESCE(:rating, rating),
                popularity = CASE WHEN popularity < :popularity THEN :popularity2 ELSE popularity END,
                updated_at = :now
            WHERE id = :id
        SQL);
        $attachMissingImdbToPinned = $pdo->prepare('UPDATE catalog_titles SET imdb_id = COALESCE(imdb_id, :imdb), end_year = COALESCE(end_year, :end_year), rating = COALESCE(rating, :rating), popularity = CASE WHEN popularity < :pop THEN :pop2 ELSE popularity END, updated_at = :now WHERE id = :id');
        $insertNew = $pdo->prepare(<<<'SQL'
            INSERT INTO catalog_titles (
                media_type, imdb_id, title, original_title,
                slug, original_slug, release_year, end_year,
                genres, rating, popularity, is_pinned, source, updated_at
            ) VALUES (
                :type, :imdb, :title, :orig_title,
                :slug, :orig_slug, :release_year, :end_year,
                :genres, :rating, :popularity, 0, 'imdb', :now
            )
        SQL);
        $insertAlias = $pdo->prepare('INSERT OR IGNORE INTO catalog_aliases (catalog_title_id, media_type, alias_slug) VALUES (:cid, :type, :slug)');

        try {
            // Skip header row
            gzgets($bHandle);
            $pdo->beginTransaction();

            while (! gzeof($bHandle)) {
                $line = gzgets($bHandle);
                if ($line === false) {
                    break;
                }

                $cols = explode("\t", rtrim($line, "\r\n"));
                if (count($cols) < 9) {
                    continue;
                }

                [$tconst, $titleType, $primaryTitle, $originalTitle, $isAdult, $startYearRaw, $endYearRaw, , $genresRaw] = $cols;

                if (! isset($allowedTypes[$titleType]) || $isAdult === '1') {
                    continue;
                }

                $hasRatingsFilter = $ratingsMap !== [];
                if ($hasRatingsFilter && ! isset($ratingsMap[$tconst])) {
                    $skippedVotes++;

                    continue;
                }

                $genresCsv = ($genresRaw !== '' && $genresRaw !== '\N') ? trim($genresRaw) : '';
                if ($genresCsv === '') {
                    continue;
                }

                $typeCode = $allowedTypes[$titleType];
                $releaseYear = ($startYearRaw !== '\N' && is_numeric($startYearRaw)) ? (int) $startYearRaw : null;
                $endYear = ($endYearRaw !== '\N' && is_numeric($endYearRaw)) ? (int) $endYearRaw : null;
                $slug = self::normalizeSlug($primaryTitle);
                if ($slug === '') {
                    continue;
                }

                $origTitleClean = ($originalTitle !== '\N' && trim($originalTitle) !== '' && trim($originalTitle) !== trim($primaryTitle))
                    ? trim($originalTitle)
                    : null;
                $origSlug = $origTitleClean !== null ? self::normalizeSlug($origTitleClean) : null;
                if ($origSlug === '' || $origSlug === $slug) {
                    $origSlug = null;
                }

                $ratingInfo = $ratingsMap[$tconst] ?? null;
                $rating = $ratingInfo !== null ? $ratingInfo['rating'] : null;
                $popularity = $ratingInfo !== null ? (float) $ratingInfo['votes'] : 1.0;

                // Protect manually pinned local rows from being overwritten
                if ($releaseYear !== null) {
                    $findPinnedBySlugYear->execute([':type' => $typeCode, ':slug' => $slug, ':year' => $releaseYear]);
                    $pinnedRow = $findPinnedBySlugYear->fetch();
                    if (is_array($pinnedRow)) {
                        $findByImdb->execute([':imdb' => $tconst]);
                        if (! is_array($findByImdb->fetch())) {
                            $attachMissingImdbToPinned->execute([
                                ':imdb' => $tconst,
                                ':end_year' => $endYear,
                                ':rating' => $rating,
                                ':pop' => $popularity,
                                ':pop2' => $popularity,
                                ':now' => $now,
                                ':id' => (int) $pinnedRow['id'],
                            ]);
                        }
                        $skippedPinned++;

                        continue;
                    }
                }

                $findByImdb->execute([':imdb' => $tconst]);
                $existing = $findByImdb->fetch();

                if (is_array($existing)) {
                    if (((int) $existing['is_pinned']) === 1) {
                        $skippedPinned++;

                        continue;
                    }

                    $updateExisting->execute([
                        ':title' => trim($primaryTitle),
                        ':orig_title' => $origTitleClean,
                        ':slug' => $slug,
                        ':orig_slug' => $origSlug,
                        ':release_year' => $releaseYear,
                        ':end_year' => $endYear,
                        ':genres' => $genresCsv,
                        ':genres2' => $genresCsv,
                        ':rating' => $rating,
                        ':popularity' => $popularity,
                        ':popularity2' => $popularity,
                        ':now' => $now,
                        ':id' => (int) $existing['id'],
                    ]);
                    if ($origSlug !== null) {
                        $insertAlias->execute([':cid' => (int) $existing['id'], ':type' => $typeCode, ':slug' => $origSlug]);
                    }
                    $updated++;
                } else {
                    $insertNew->execute([
                        ':type' => $typeCode,
                        ':imdb' => $tconst,
                        ':title' => trim($primaryTitle),
                        ':orig_title' => $origTitleClean,
                        ':slug' => $slug,
                        ':orig_slug' => $origSlug,
                        ':release_year' => $releaseYear,
                        ':end_year' => $endYear,
                        ':genres' => $genresCsv,
                        ':rating' => $rating,
                        ':popularity' => $popularity,
                        ':now' => $now,
                    ]);
                    $newId = (int) $pdo->lastInsertId();
                    if ($origSlug !== null) {
                        $insertAlias->execute([':cid' => $newId, ':type' => $typeCode, ':slug' => $origSlug]);
                    }
                    $imported++;
                }

                $processedInTx++;
                if ($processedInTx >= 5000) {
                    $pdo->commit();
                    $pdo->beginTransaction();
                    $processedInTx = 0;

                    if ($progressCallback !== null) {
                        $progressCallback($imported + $updated);
                    }
                }
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            gzclose($bHandle);
        }

        $this->setMeta('last_imdb_sync', now()->toIso8601String());

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped_votes' => $skippedVotes,
            'skipped_pinned' => $skippedPinned,
        ];
    }

    /**
     * Download IMDb non-commercial public datasets to temporary storage and import them safely.
     *
     * @return array{imported: int, updated: int, skipped_votes: int, skipped_pinned: int}
     */
    public function syncImdbFromRemote(int $minVotes = 200, ?callable $progressCallback = null): array
    {
        $tmpDir = dirname($this->databasePath).'/tmp';
        File::ensureDirectoryExists($tmpDir);

        $ratingsPath = $tmpDir.'/title.ratings.tsv.gz';
        $basicsPath = $tmpDir.'/title.basics.tsv.gz';

        try {
            $ratingsResp = Http::timeout(120)->sink($ratingsPath)->get('https://datasets.imdbws.com/title.ratings.tsv.gz');
            if (! $ratingsResp->successful() || ! is_file($ratingsPath)) {
                throw new RuntimeException("Failed downloading IMDb ratings dataset (HTTP {$ratingsResp->status()}).");
            }

            $basicsResp = Http::timeout(180)->sink($basicsPath)->get('https://datasets.imdbws.com/title.basics.tsv.gz');
            if (! $basicsResp->successful() || ! is_file($basicsPath)) {
                throw new RuntimeException("Failed downloading IMDb basics dataset (HTTP {$basicsResp->status()}).");
            }

            return $this->importImdbDatasets($basicsPath, $ratingsPath, $minVotes, $progressCallback);
        } finally {
            @unlink($ratingsPath);
            @unlink($basicsPath);
        }
    }

    /**
     * Sync owned MediaItem & Series rows into offline_catalog.sqlite, preserving and pinning manual matches.
     *
     * @return array{movies_synced: int, series_synced: int, pinned_manual: int, collections_imported: int, db_genres_backfilled: int}
     */
    public function syncLocalLibrary(bool $backfillEmptyDbGenres = false): array
    {
        $pdo = $this->connection();
        $moviesSynced = 0;
        $seriesSynced = 0;
        $pinnedManual = 0;
        $collectionsImported = 0;
        $dbGenresBackfilled = 0;

        // Import collections_extended.json if present on disk
        $collectionsJsonPath = storage_path('app/metadata-index/collections_extended.json');
        if (File::isFile($collectionsJsonPath)) {
            $decoded = json_decode((string) File::get($collectionsJsonPath), true);
            if (is_array($decoded)) {
                $pdo->beginTransaction();
                try {
                    foreach ($decoded as $col) {
                        if (! is_array($col) || empty($col['name'])) {
                            continue;
                        }
                        $this->upsertCollection(
                            (string) $col['name'],
                            isset($col['id']) && is_numeric($col['id']) ? (int) $col['id'] : null,
                            isset($col['poster_path']) ? (string) $col['poster_path'] : null
                        );
                        $collectionsImported++;
                    }
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    Log::warning('OfflineCatalog collections_extended import failed: '.$e->getMessage());
                }
            }
        }

        MediaItem::withoutGlobalScopes()
            ->with('genres')
            ->chunkById(200, function ($items) use (&$moviesSynced, &$pinnedManual, &$dbGenresBackfilled, $backfillEmptyDbGenres): void {
                $pdo = $this->connection();
                $pdo->beginTransaction();
                try {
                    foreach ($items as $movie) {
                        /** @var MediaItem $movie */
                        $genres = $movie->genres->pluck('name_en')->filter()->values()->all();
                        $stem = $movie->file_path ? pathinfo($movie->file_path, PATHINFO_FILENAME) : '';
                        $titleSlug = self::normalizeSlug($movie->title);
                        $stemSlug = $stem !== '' ? self::normalizeSlug($stem) : '';

                        // Detect manual or non-TMDb-exact match so bulk syncs never overwrite it
                        $isManual = empty($movie->tmdb_id)
                            || ($stemSlug !== '' && $titleSlug !== '' && $stemSlug !== $titleSlug && ! str_starts_with($stemSlug, $titleSlug));

                        $aliases = array_filter([$movie->title, $movie->original_title, $movie->title_ar, $stem]);

                        if ($isManual) {
                            $this->pinManualMatch([
                                'media_type' => 'm',
                                'imdb_id' => $movie->imdb_id,
                                'tmdb_id' => is_numeric($movie->tmdb_id) ? (int) $movie->tmdb_id : null,
                                'title' => $movie->title,
                                'original_title' => $movie->original_title,
                                'title_ar' => $movie->title_ar,
                                'release_year' => $movie->release_year,
                                'original_language' => $movie->original_language,
                                'origin_country' => $movie->origin_country,
                                'genres' => $genres,
                                'collection_name' => $movie->collection_name,
                                'collection_id' => $movie->collection_id,
                                'collection_poster' => $movie->collection_poster,
                                'rating' => $movie->rating,
                                'popularity' => max(1000.0, (float) $movie->vote_count),
                                'aliases' => $aliases,
                                'source' => 'local_manual',
                            ]);
                            $pinnedManual++;
                        } else {
                            $this->upsertTitle([
                                'media_type' => 'm',
                                'imdb_id' => $movie->imdb_id,
                                'tmdb_id' => (int) $movie->tmdb_id,
                                'title' => $movie->title,
                                'original_title' => $movie->original_title,
                                'title_ar' => $movie->title_ar,
                                'release_year' => $movie->release_year,
                                'original_language' => $movie->original_language,
                                'origin_country' => $movie->origin_country,
                                'genres' => $genres,
                                'collection_name' => $movie->collection_name,
                                'collection_id' => $movie->collection_id,
                                'collection_poster' => $movie->collection_poster,
                                'rating' => $movie->rating,
                                'popularity' => max(100.0, (float) $movie->vote_count),
                                'aliases' => $aliases,
                                'source' => 'local',
                            ], true);
                        }

                        if ($backfillEmptyDbGenres && $genres === []) {
                            $match = $this->lookupMovie(
                                $movie->title,
                                $movie->release_year,
                                is_numeric($movie->tmdb_id) ? (int) $movie->tmdb_id : null,
                                $movie->imdb_id,
                                $stem !== '' ? $stem : null
                            );
                            if (is_array($match) && ! empty($match['genres'])) {
                                $genreIds = $this->resolveOrCreateGenreIds($match['genres']);
                                if ($genreIds !== []) {
                                    $movie->genres()->syncWithoutDetaching($genreIds);
                                    $dbGenresBackfilled++;
                                }
                            }
                        }

                        $moviesSynced++;
                    }
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            });

        Series::withoutGlobalScopes()
            ->with('genres')
            ->chunkById(200, function ($items) use (&$seriesSynced, &$pinnedManual, &$dbGenresBackfilled, $backfillEmptyDbGenres): void {
                $pdo = $this->connection();
                $pdo->beginTransaction();
                try {
                    foreach ($items as $series) {
                        /** @var Series $series */
                        $genres = $series->genres->pluck('name_en')->filter()->values()->all();
                        $folderStem = $series->folder_path ? basename(str_replace('\\', '/', $series->folder_path)) : '';
                        $titleSlug = self::normalizeSlug($series->title);
                        $folderSlug = $folderStem !== '' ? self::normalizeSlug($folderStem) : '';

                        $isManual = empty($series->tmdb_id)
                            || ($folderSlug !== '' && $titleSlug !== '' && $folderSlug !== $titleSlug && ! str_starts_with($folderSlug, $titleSlug));

                        $aliases = array_filter([$series->title, $series->original_title, $series->title_ar, $folderStem]);

                        if ($isManual) {
                            $this->pinManualMatch([
                                'media_type' => 's',
                                'imdb_id' => $series->imdb_id,
                                'tmdb_id' => is_numeric($series->tmdb_id) ? (int) $series->tmdb_id : null,
                                'title' => $series->title,
                                'original_title' => $series->original_title,
                                'title_ar' => $series->title_ar,
                                'release_year' => $series->release_year,
                                'end_year' => $series->end_year,
                                'original_language' => $series->original_language,
                                'origin_country' => $series->origin_country,
                                'genres' => $genres,
                                'rating' => $series->rating,
                                'popularity' => 1000.0,
                                'aliases' => $aliases,
                                'source' => 'local_manual',
                            ]);
                            $pinnedManual++;
                        } else {
                            $this->upsertTitle([
                                'media_type' => 's',
                                'imdb_id' => $series->imdb_id,
                                'tmdb_id' => (int) $series->tmdb_id,
                                'title' => $series->title,
                                'original_title' => $series->original_title,
                                'title_ar' => $series->title_ar,
                                'release_year' => $series->release_year,
                                'end_year' => $series->end_year,
                                'original_language' => $series->original_language,
                                'origin_country' => $series->origin_country,
                                'genres' => $genres,
                                'rating' => $series->rating,
                                'popularity' => 100.0,
                                'aliases' => $aliases,
                                'source' => 'local',
                            ], true);
                        }

                        if ($backfillEmptyDbGenres && $genres === []) {
                            $match = $this->lookupSeries(
                                $series->title,
                                $series->release_year,
                                is_numeric($series->tmdb_id) ? (int) $series->tmdb_id : null,
                                $series->imdb_id,
                                $folderStem !== '' ? $folderStem : null
                            );
                            if (is_array($match) && ! empty($match['genres'])) {
                                $genreIds = $this->resolveOrCreateGenreIds($match['genres']);
                                if ($genreIds !== []) {
                                    $series->genres()->syncWithoutDetaching($genreIds);
                                    $dbGenresBackfilled++;
                                }
                            }
                        }

                        $seriesSynced++;
                    }
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            });

        $this->setMeta('last_local_sync', now()->toIso8601String());

        return [
            'movies_synced' => $moviesSynced,
            'series_synced' => $seriesSynced,
            'pinned_manual' => $pinnedManual,
            'collections_imported' => $collectionsImported,
            'db_genres_backfilled' => $dbGenresBackfilled,
        ];
    }

    /**
     * Fetch curated TMDb discover packs (popular, recent, Arabic, Indian, Animation for movies & TV)
     * into offline_catalog.sqlite while leaving pinned local records untouched.
     *
     * @return array{configured: bool, movies_upserted: int, series_upserted: int}
     */
    public function syncTmdbPack(TmdbProvider $tmdb, int $pagesPerStream = 5, ?callable $progressCallback = null): array
    {
        if (! $tmdb->isConfigured()) {
            return ['configured' => false, 'movies_upserted' => 0, 'series_upserted' => 0];
        }

        $apiKey = AppSetting::get('tmdb_api_key', config('services.tmdb.key'));
        if (empty($apiKey)) {
            return ['configured' => false, 'movies_upserted' => 0, 'series_upserted' => 0];
        }

        $pages = max(1, min(50, $pagesPerStream));
        $movieGenreMap = $this->fetchTmdbGenreMap('movie', (string) $apiKey);
        $tvGenreMap = $this->fetchTmdbGenreMap('tv', (string) $apiKey);

        $movieStreams = [
            ['sort_by' => 'popularity.desc', 'vote_count.gte' => 50],
            ['sort_by' => 'vote_count.desc'],
            ['sort_by' => 'popularity.desc', 'primary_release_date.gte' => '2020-01-01'],
            ['sort_by' => 'popularity.desc', 'with_original_language' => 'ar'],
            ['sort_by' => 'popularity.desc', 'with_original_language' => 'hi|ta|te|ml|kn'],
            ['sort_by' => 'popularity.desc', 'with_genres' => '16'],
        ];

        $tvStreams = [
            ['sort_by' => 'popularity.desc', 'vote_count.gte' => 30],
            ['sort_by' => 'popularity.desc', 'with_original_language' => 'ar'],
            ['sort_by' => 'popularity.desc', 'with_genres' => '16'],
        ];

        $moviesUpserted = 0;
        $seriesUpserted = 0;

        foreach ($movieStreams as $streamParams) {
            for ($page = 1; $page <= $pages; $page++) {
                $results = $this->fetchTmdbDiscoverPage('movie', (string) $apiKey, array_merge($streamParams, ['page' => $page]));
                if ($results === []) {
                    break;
                }

                $pdo = $this->connection();
                $pdo->beginTransaction();
                try {
                    foreach ($results as $row) {
                        $title = trim((string) ($row['title'] ?? ($row['original_title'] ?? '')));
                        if ($title === '' || empty($row['id'])) {
                            continue;
                        }
                        $genres = $this->mapTmdbGenreIds($row['genre_ids'] ?? [], $movieGenreMap);
                        $year = ! empty($row['release_date']) ? (int) substr((string) $row['release_date'], 0, 4) : null;

                        $this->upsertTitle([
                            'media_type' => 'm',
                            'tmdb_id' => (int) $row['id'],
                            'title' => $title,
                            'original_title' => $row['original_title'] ?? null,
                            'release_year' => $year,
                            'original_language' => $row['original_language'] ?? null,
                            'genres' => $genres,
                            'rating' => isset($row['vote_average']) ? (float) $row['vote_average'] : null,
                            'popularity' => isset($row['popularity']) ? (float) $row['popularity'] : 1.0,
                            'source' => 'tmdb',
                        ], true);
                        $moviesUpserted++;
                    }
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    Log::warning('OfflineCatalog syncTmdbPack movie batch failed: '.$e->getMessage());
                }

                if ($progressCallback !== null) {
                    $progressCallback($moviesUpserted + $seriesUpserted);
                }
            }
        }

        foreach ($tvStreams as $streamParams) {
            for ($page = 1; $page <= $pages; $page++) {
                $results = $this->fetchTmdbDiscoverPage('tv', (string) $apiKey, array_merge($streamParams, ['page' => $page]));
                if ($results === []) {
                    break;
                }

                $pdo = $this->connection();
                $pdo->beginTransaction();
                try {
                    foreach ($results as $row) {
                        $title = trim((string) ($row['name'] ?? ($row['original_name'] ?? '')));
                        if ($title === '' || empty($row['id'])) {
                            continue;
                        }
                        $genres = $this->mapTmdbGenreIds($row['genre_ids'] ?? [], $tvGenreMap);
                        $year = ! empty($row['first_air_date']) ? (int) substr((string) $row['first_air_date'], 0, 4) : null;
                        $country = is_array($row['origin_country'] ?? null) && ! empty($row['origin_country'][0])
                            ? (string) $row['origin_country'][0]
                            : null;

                        $this->upsertTitle([
                            'media_type' => 's',
                            'tmdb_id' => (int) $row['id'],
                            'title' => $title,
                            'original_title' => $row['original_name'] ?? null,
                            'release_year' => $year,
                            'original_language' => $row['original_language'] ?? null,
                            'origin_country' => $country,
                            'genres' => $genres,
                            'rating' => isset($row['vote_average']) ? (float) $row['vote_average'] : null,
                            'popularity' => isset($row['popularity']) ? (float) $row['popularity'] : 1.0,
                            'source' => 'tmdb',
                        ], true);
                        $seriesUpserted++;
                    }
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    Log::warning('OfflineCatalog syncTmdbPack series batch failed: '.$e->getMessage());
                }

                if ($progressCallback !== null) {
                    $progressCallback($moviesUpserted + $seriesUpserted);
                }
            }
        }

        $this->setMeta('last_tmdb_sync', now()->toIso8601String());

        return [
            'configured' => true,
            'movies_upserted' => $moviesUpserted,
            'series_upserted' => $seriesUpserted,
        ];
    }

    /**
     * Enrich incomplete offline catalog rows (missing genres, language, or series end_year) using the OMDb API key.
     *
     * @return array{configured: bool, checked: int, enriched: int}
     */
    public function enrichMissingWithOmdb(OmdbProvider $omdb, int $limit = 30): array
    {
        if (! $omdb->isConfigured()) {
            return ['configured' => false, 'checked' => 0, 'enriched' => 0];
        }

        $pdo = $this->connection();
        $stmt = $pdo->prepare(<<<'SQL'
            SELECT id, media_type, imdb_id, title
            FROM catalog_titles
            WHERE is_pinned = 0
              AND imdb_id IS NOT NULL
              AND imdb_id != ''
              AND (genres = '' OR original_language IS NULL OR (media_type = 's' AND end_year IS NULL))
            ORDER BY popularity DESC
            LIMIT :limit
        SQL);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        $candidates = $stmt->fetchAll();

        $checked = 0;
        $enriched = 0;

        foreach ($candidates as $cand) {
            $checked++;
            $details = $omdb->getMovieDetails((string) $cand['imdb_id']);
            if (! is_array($details)) {
                continue;
            }

            $genres = is_array($details['genres'] ?? null) ? $details['genres'] : [];
            $origLang = $details['original_language'] ?? null;
            $originCountry = $details['origin_country'] ?? null;
            $endYear = $details['end_year'] ?? null;

            if ($genres === [] && $origLang === null && $endYear === null) {
                continue;
            }

            $this->upsertTitle([
                'media_type' => (string) $cand['media_type'],
                'imdb_id' => (string) $cand['imdb_id'],
                'title' => (string) ($details['title'] ?: $cand['title']),
                'release_year' => $details['release_year'] ?? null,
                'end_year' => $endYear,
                'original_language' => $origLang,
                'origin_country' => $originCountry,
                'genres' => $genres,
                'rating' => $details['rating'] ?? null,
                'popularity' => isset($details['vote_count']) ? (float) $details['vote_count'] : 0.0,
                'source' => 'omdb',
            ], true);
            $enriched++;
        }

        $this->setMeta('last_omdb_sync', now()->toIso8601String());

        return [
            'configured' => true,
            'checked' => $checked,
            'enriched' => $enriched,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        if (! is_file($this->databasePath)) {
            return [
                'exists' => false,
                'path' => str_replace('\\', '/', $this->databasePath),
                'file_size_bytes' => 0,
                'movies_count' => 0,
                'series_count' => 0,
                'total_count' => 0,
                'pinned_count' => 0,
                'collections_count' => 0,
                'aliases_count' => 0,
                'last_imdb_sync' => null,
                'last_tmdb_sync' => null,
                'last_omdb_sync' => null,
                'last_local_sync' => null,
            ];
        }

        $pdo = $this->connection();

        $countsStmt = $pdo->query(<<<'SQL'
            SELECT
                SUM(CASE WHEN media_type = 'm' THEN 1 ELSE 0 END) AS movies_count,
                SUM(CASE WHEN media_type = 's' THEN 1 ELSE 0 END) AS series_count,
                SUM(CASE WHEN is_pinned = 1 THEN 1 ELSE 0 END) AS pinned_count,
                COUNT(*) AS total_count
            FROM catalog_titles
        SQL);
        $counts = $countsStmt !== false ? ($countsStmt->fetch() ?: []) : [];

        $collectionsStmt = $pdo->query('SELECT COUNT(*) FROM catalog_collections');
        $collectionsCount = $collectionsStmt !== false ? (int) $collectionsStmt->fetchColumn() : 0;

        $aliasesStmt = $pdo->query('SELECT COUNT(*) FROM catalog_aliases');
        $aliasesCount = $aliasesStmt !== false ? (int) $aliasesStmt->fetchColumn() : 0;

        $metaStmt = $pdo->query('SELECT key, value FROM catalog_meta');
        $metaRows = $metaStmt !== false ? $metaStmt->fetchAll() : [];
        /** @var array<string, string> $meta */
        $meta = [];
        foreach ($metaRows as $m) {
            $meta[(string) $m['key']] = (string) $m['value'];
        }

        clearstatcache(true, $this->databasePath);
        $size = (int) (@filesize($this->databasePath) ?: 0);

        return [
            'exists' => true,
            'path' => str_replace('\\', '/', $this->databasePath),
            'file_size_bytes' => $size,
            'movies_count' => (int) ($counts['movies_count'] ?? 0),
            'series_count' => (int) ($counts['series_count'] ?? 0),
            'total_count' => (int) ($counts['total_count'] ?? 0),
            'pinned_count' => (int) ($counts['pinned_count'] ?? 0),
            'collections_count' => $collectionsCount,
            'aliases_count' => $aliasesCount,
            'last_imdb_sync' => $meta['last_imdb_sync'] ?? null,
            'last_tmdb_sync' => $meta['last_tmdb_sync'] ?? null,
            'last_omdb_sync' => $meta['last_omdb_sync'] ?? null,
            'last_local_sync' => $meta['last_local_sync'] ?? null,
        ];
    }

    protected function setMeta(string $key, string $value): void
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('INSERT OR REPLACE INTO catalog_meta (key, value, updated_at) VALUES (:key, :val, :now)');
        $stmt->execute([':key' => $key, ':val' => $value, ':now' => time()]);
    }

    /**
     * @return ?array<string, mixed>
     */
    protected function findExistingRow(
        string $typeCode,
        ?string $imdbId,
        ?int $tmdbId,
        string $slug,
        ?int $releaseYear
    ): ?array {
        $pdo = $this->connection();

        if ($imdbId !== null) {
            $stmt = $pdo->prepare('SELECT * FROM catalog_titles WHERE imdb_id = :imdb LIMIT 1');
            $stmt->execute([':imdb' => $imdbId]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $row;
            }
        }

        if ($tmdbId !== null) {
            $stmt = $pdo->prepare('SELECT * FROM catalog_titles WHERE media_type = :type AND tmdb_id = :tmdb LIMIT 1');
            $stmt->execute([':type' => $typeCode, ':tmdb' => $tmdbId]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $row;
            }
        }

        if ($releaseYear !== null) {
            $stmt = $pdo->prepare('SELECT * FROM catalog_titles WHERE media_type = :type AND slug = :slug AND release_year = :year ORDER BY is_pinned DESC LIMIT 1');
            $stmt->execute([':type' => $typeCode, ':slug' => $slug, ':year' => $releaseYear]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $row;
            }
        }

        $stmt = $pdo->prepare('SELECT * FROM catalog_titles WHERE media_type = :type AND slug = :slug AND is_pinned = 1 LIMIT 1');
        $stmt->execute([':type' => $typeCode, ':slug' => $slug]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    protected function isExternalIdAvailable(string $column, string|int $value, string $typeCode, ?int $excludeId): bool
    {
        $pdo = $this->connection();

        if ($column === 'imdb_id') {
            $sql = 'SELECT id FROM catalog_titles WHERE imdb_id = :val';
            $params = [':val' => $value];
        } else {
            $sql = 'SELECT id FROM catalog_titles WHERE media_type = :type AND tmdb_id = :val';
            $params = [':type' => $typeCode, ':val' => $value];
        }

        if ($excludeId !== null) {
            $sql .= ' AND id != :eid';
            $params[':eid'] = $excludeId;
        }

        $stmt = $pdo->prepare($sql.' LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetch() === false;
    }

    /**
     * @param  array<int, ?string>  $rawAliases
     */
    protected function syncAliases(int $catalogTitleId, string $typeCode, array $rawAliases): void
    {
        $pdo = $this->connection();
        $ins = $pdo->prepare('INSERT OR IGNORE INTO catalog_aliases (catalog_title_id, media_type, alias_slug) VALUES (:cid, :type, :slug)');

        $seen = [];
        foreach ($rawAliases as $alias) {
            if ($alias === null || trim($alias) === '') {
                continue;
            }
            $aSlug = self::normalizeSlug($alias);
            if ($aSlug === '' || isset($seen[$aSlug])) {
                continue;
            }
            $seen[$aSlug] = true;
            $ins->execute([
                ':cid' => $catalogTitleId,
                ':type' => $typeCode,
                ':slug' => $aSlug,
            ]);
        }
    }

    protected function normalizeImdbId(?string $imdbId): ?string
    {
        if ($imdbId === null) {
            return null;
        }

        $trimmed = trim($imdbId);
        if (preg_match('/(tt\d+)/i', $trimmed, $m)) {
            return strtolower($m[1]);
        }

        return null;
    }

    /**
     * @param  array<int, mixed>|string  $genres
     */
    protected function normalizeGenresCsv(array|string $genres): string
    {
        if (is_string($genres)) {
            $list = explode(',', $genres);
        } else {
            $list = $genres;
        }

        $clean = [];
        foreach ($list as $g) {
            $item = trim((string) $g);
            if ($item !== '' && strtoupper($item) !== 'N/A' && ! in_array($item, $clean, true)) {
                $clean[] = $item;
            }
        }

        return implode(',', $clean);
    }

    /**
     * @param  list<string>  $genreNames
     * @return list<int>
     */
    protected function resolveOrCreateGenreIds(array $genreNames): array
    {
        $ids = [];
        foreach ($genreNames as $name) {
            $slug = Str::slug($name);
            if ($slug === '') {
                continue;
            }
            $genre = Genre::firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $name, 'name_ar' => $name]
            );
            $ids[] = $genre->id;
        }

        return $ids;
    }

    /**
     * @return array<int, string>
     */
    protected function fetchTmdbGenreMap(string $type, string $apiKey): array
    {
        try {
            $response = Http::timeout(8)->get("https://api.themoviedb.org/3/genre/{$type}/list", [
                'api_key' => $apiKey,
                'language' => 'en-US',
            ]);
            if ($response->successful()) {
                $map = [];
                foreach ($response->json('genres', []) as $g) {
                    if (isset($g['id'], $g['name'])) {
                        $map[(int) $g['id']] = (string) $g['name'];
                    }
                }

                return $map;
            }
        } catch (\Throwable $e) {
            Log::warning("OfflineCatalog TMDb genre list ({$type}) failed: ".$e->getMessage());
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, array<string, mixed>>
     */
    protected function fetchTmdbDiscoverPage(string $type, string $apiKey, array $params): array
    {
        try {
            $response = Http::timeout(10)->get("https://api.themoviedb.org/3/discover/{$type}", array_merge([
                'api_key' => $apiKey,
                'include_adult' => 'false',
                'language' => 'en-US',
            ], $params));

            if ($response->successful()) {
                $results = $response->json('results', []);

                return is_array($results) ? $results : [];
            }
        } catch (\Throwable $e) {
            Log::warning("OfflineCatalog TMDb discover ({$type}) failed: ".$e->getMessage());
        }

        return [];
    }

    /**
     * @param  array<int, int|string>  $genreIds
     * @param  array<int, string>  $genreMap
     * @return list<string>
     */
    protected function mapTmdbGenreIds(array $genreIds, array $genreMap): array
    {
        $names = [];
        foreach ($genreIds as $gid) {
            $intId = (int) $gid;
            if (isset($genreMap[$intId])) {
                $names[] = $genreMap[$intId];
            }
        }

        return $names;
    }
}
