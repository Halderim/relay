<?php

namespace App\Search;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\DatabaseEngine;

/**
 * Scout's database engine, tuned for Message text on MariaDB FULLTEXT indexes:
 * every word must occur, and words match as prefixes ("deplo" finds
 * "deployment"), except stopwords and words too short to be indexed. Where
 * FULLTEXT can't help, it falls back to Scout's LIKE search: on SQLite (the test
 * database), and for queries made only of such words.
 */
class MessageSearchEngine extends DatabaseEngine
{
    /** InnoDB's innodb_ft_min_token_size default: shorter words aren't indexed. */
    private const MIN_TOKEN_LENGTH = 3;

    /**
     * InnoDB's default stopwords (information_schema.INNODB_FT_DEFAULT_STOPWORD in
     * MariaDB 11.8). They aren't indexed, so requiring one would find nothing.
     */
    private const STOPWORDS = [
        'about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was',
        'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www',
    ];

    /**
     * The query in MariaDB's boolean mode: "+word*" for every word long enough,
     * with the user's own operators removed so input can't change the syntax.
     */
    public static function booleanQuery(string $query): string
    {
        return collect(preg_split('/\s+/u', $query) ?: [])
            ->map(fn (string $word): string => trim((string) preg_replace('/[+\-<>()~*"@]+/u', ' ', $word)))
            ->flatMap(fn (string $word): array => preg_split('/\s+/u', $word) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= self::MIN_TOKEN_LENGTH
                && ! in_array(mb_strtolower($word), self::STOPWORDS, true))
            ->map(fn (string $word): string => '+'.$word.'*')
            ->implode(' ');
    }

    /**
     * @param  Builder<Model>  $builder
     * @return array<int, string>
     */
    protected function getFullTextColumns(Builder $builder)
    {
        if (! $this->canUseFullText($builder)) {
            return [];
        }

        return parent::getFullTextColumns($builder);
    }

    /**
     * Boolean mode, which the query from booleanQuery() is written for. Without it
     * MariaDB reads "+word*" in natural language mode and ignores the operators.
     *
     * @param  Builder<Model>  $builder
     * @return array<string, mixed>
     */
    protected function getFullTextOptions(Builder $builder)
    {
        return [...parent::getFullTextOptions($builder), 'mode' => 'boolean'];
    }

    /**
     * @param  EloquentBuilder<Model>  $query
     * @param  Builder<Model>  $builder
     * @param  array<int, string>  $columns
     * @param  array<int, string>  $prefixColumns
     * @param  array<int, string>  $fullTextColumns
     * @return EloquentBuilder<Model>
     */
    protected function addTextSearchConstraints($query, Builder $builder, array $columns, array $prefixColumns = [], array $fullTextColumns = [])
    {
        if ($fullTextColumns !== []) {
            $builder = clone $builder;
            $builder->query = self::booleanQuery((string) $builder->query);
        }

        return parent::addTextSearchConstraints($query, $builder, $columns, $prefixColumns, $fullTextColumns);
    }

    /**
     * @param  Builder<Model>  $builder
     */
    private function canUseFullText(Builder $builder): bool
    {
        return in_array($builder->modelConnectionType(), ['mysql', 'mariadb'], true)
            && self::booleanQuery((string) $builder->query) !== '';
    }
}
