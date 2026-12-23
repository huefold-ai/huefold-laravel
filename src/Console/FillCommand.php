<?php

namespace HueFold\Laravel\Console;

use HueFold\Laravel\Autopilot\Article;
use HueFold\Laravel\Autopilot\ArticleMap;
use HueFold\Laravel\Autopilot\Writer;
use HueFold\Laravel\HueFoldException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Fills empty short fields or relations of existing articles, such as missing meta descriptions.
 * Without --apply it only says how many there are and what it costs. A field with a text is never replaced.
 */
class FillCommand extends Command
{
    protected $signature = 'huefold:fill {article : The name in huefold.autopilot.articles}
        {--field= : The field or relation to fill}
        {--limit=50 : How many articles at most}
        {--apply : Write them (spends credits and saves)}
        {--yes : Do not ask before spending credits}';

    protected $description = 'Fill one empty field of existing articles with HueFold';

    public function handle(Writer $writer): int
    {
        $map = ArticleMap::findOrExplain((string) $this->argument('article'));
        $name = (string) $this->option('field');
        $field = $map->fields()[$name] ?? null;
        $isRelation = isset($map->relations()[$name]);
        if ($field === null && ! $isRelation) {
            $this->error('Choose --field from: '.implode(', ', [...array_keys($map->fields()), ...array_keys($map->relations())]).'.');

            return self::FAILURE;
        }
        if (in_array($field['type'] ?? null, ['html', 'slug'], true)) {
            $this->error('Article bodies and addresses are not filled in bulk. Use the panel.');

            return self::FAILURE;
        }

        $empty = $map->model()->newQuery()->when($isRelation,
            fn (Builder $query) => $query->whereDoesntHave($name),
            fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->whereNull($name)->orWhere($name, '')));
        $key = $map->model()->getKeyName();
        $count = (clone $empty)->count();
        $ids = $empty->orderBy($key)->limit(max(1, (int) $this->option('limit')))->pluck($key)->all();
        if ($ids === []) {
            $this->info("No {$map->name} has an empty {$name}.");

            return self::SUCCESS;
        }

        // The first version is used: nobody is choosing here.
        $request = fn ($article): array => ['task' => 'write', 'topic' => '', 'tone' => null, 'length' => null, 'fields' => [$name], 'context' => Article::context($map, $article)];
        $articles = array_filter(array_map(fn ($id) => $map->model()->newQuery()->find($id), $ids), fn ($article): bool => $article !== null && Article::context($map, $article) !== []);
        if ($articles === []) {
            $this->error('These articles have no text to work from.');

            return self::FAILURE;
        }
        try {
            $quote = $writer->quote($map, $request(reset($articles)));
        } catch (HueFoldException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $total = $quote['credits'] * count($articles);
        $this->line("{$count} ".Str::plural('article', $count)." with an empty {$name}. This run: ".count($articles).", up to {$total} credits".($quote['available'] !== null ? " of the {$quote['available']} you have." : '.'));
        if (! $this->option('apply')) {
            $this->line('Nothing was written. Add --apply to write and save them.');

            return self::SUCCESS;
        }
        if (! $this->option('yes') && ! $this->confirm('Write and save them?')) {
            return self::SUCCESS;
        }

        $saved = $failed = $credits = 0;
        foreach ($articles as $article) {
            try {
                $run = $writer->finish($map, 'console', (string) Str::uuid(), $request($article));
                $credits += (int) $run->credits_used;
                // Somebody may have filled it while HueFold was writing.
                $article->refresh();
                $filled = $isRelation ? $article->{$name}()->exists() : trim((string) $article->getAttribute($name)) !== '';
                if (! $filled && isset($run->answer[$name])) {
                    Article::save($article, [$name => $run->answer[$name]]);
                    $saved++;
                    $this->line("  {$article->getKey()}: ".($isRelation ? implode(', ', array_column($run->answer[$name]['options'][0], 'label')) : $run->answer[$name]['options'][0]));
                }
            } catch (HueFoldException $exception) {
                $failed++;
                $this->warn("  {$article->getKey()}: {$exception->getMessage()}");
                // No credits, a wrong key or too many requests will not get better with the next one.
                if (in_array($exception->status, [401, 402, 403, 429], true)) {
                    break;
                }
            }
        }
        $this->info("{$saved} saved, {$failed} failed, {$credits} ".Str::plural('credit', $credits).' used.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
