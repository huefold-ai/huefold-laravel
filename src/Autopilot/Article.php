<?php

namespace HueFold\Laravel\Autopilot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Writes an answer to the site's own model. Only the console does this; the panel fills the form instead. */
final class Article
{
    /**
     * @param  array<string, array{kind: string, options: list<mixed>}>  $answer
     * @param  array<string, mixed>  $values  set on the row as they are (a new article's `draft` values)
     */
    public static function save(Model $article, array $answer, array $values = []): Model
    {
        return DB::connection($article->getConnectionName())->transaction(function () use ($article, $answer, $values): Model {
            $relations = [];
            foreach ($answer as $name => $field) {
                if ($field['kind'] === 'ids') {
                    $relations[$name] = array_column($field['options'][0], 'id');
                } else {
                    $values = [$name => $field['options'][0], ...$values];
                }
            }
            $article->forceFill($values)->save();
            foreach ($relations as $name => $ids) {
                $article->{$name}()->sync($ids);
            }

            return $article;
        });
    }

    /** @return array<string, string> the texts the article has now, for the prompt */
    public static function context(ArticleMap $map, Model $article): array
    {
        $context = [];
        foreach (array_keys($map->fields()) as $name) {
            $value = $article->getAttribute($name);
            if (is_scalar($value) && trim((string) $value) !== '') {
                $context[$name] = mb_substr(trim((string) $value), 0, 20000);
            }
        }

        return $context;
    }
}
