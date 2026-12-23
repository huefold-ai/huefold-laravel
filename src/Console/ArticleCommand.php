<?php

namespace HueFold\Laravel\Console;

use HueFold\Laravel\Autopilot\Article;
use HueFold\Laravel\Autopilot\ArticleMap;
use HueFold\Laravel\Autopilot\Prompt;
use HueFold\Laravel\Autopilot\Writer;
use HueFold\Laravel\HueFoldException;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/** Writes one article and saves it as a draft, after showing the price. */
class ArticleCommand extends Command
{
    protected $signature = 'huefold:article {topic : What the article is about}
        {--article=post : The name in huefold.autopilot.articles}
        {--tone=practical : practical, friendly, professional, expert or simple}
        {--length=standard : short, standard or long}
        {--show : Print it instead of saving it}
        {--yes : Do not ask before spending credits}';

    protected $description = 'Write an article with HueFold and save it as a draft';

    public function handle(Writer $writer): int
    {
        $map = ArticleMap::findOrExplain((string) $this->option('article'));
        if (! $this->option('show') && $map->draft() === null) {
            $this->error("Add 'draft' to huefold.autopilot.articles.{$map->name}: the values that keep a new article unpublished, for example ['published_at' => null].");

            return self::FAILURE;
        }
        if (! in_array($this->option('tone'), Prompt::TONES, true) || ! isset(Prompt::WORDS[$this->option('length')])) {
            $this->error('Unknown tone or length. See `php artisan huefold:article --help`.');

            return self::FAILURE;
        }
        $topic = trim((string) $this->argument('topic'));
        if ($topic === '' || mb_strlen($topic) > 500) {
            $this->error('Give a topic of at most 500 characters.');

            return self::FAILURE;
        }
        $request = ['task' => 'write', 'topic' => $topic, 'tone' => $this->option('tone'), 'length' => $this->option('length'),
            'fields' => [...array_keys($map->fields()), ...array_keys($map->relations())], 'context' => []];

        try {
            $quote = $writer->quote($map, $request);
            $this->line("Up to {$quote['credits']} HueFold credits".($quote['available'] !== null ? " of the {$quote['available']} you have." : '.'));
            if (! $this->option('yes') && ! $this->confirm('Write it?')) {
                return self::SUCCESS;
            }
            $this->line('Writing…');
            $run = $writer->finish($map, 'console', (string) Str::uuid(), $request);
        } catch (HueFoldException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('show')) {
            foreach ($run->answer as $name => $field) {
                $this->line("<info>{$name}</info>: ".($field['kind'] === 'ids' ? implode(', ', array_column($field['options'][0], 'label')) : $field['options'][0]));
            }

            return self::SUCCESS;
        }
        try {
            $article = Article::save($map->model(), $run->answer, $map->draft());
        } catch (QueryException $exception) {
            $this->error('Your database refused the article: '.$exception->getMessage());
            $this->line("Add the missing columns to 'draft'. What was written is in huefold_autopilot_runs, id {$run->id}; it is not lost.");

            return self::FAILURE;
        }
        $this->info("Saved as a draft: {$map->name} {$article->getKey()}. {$run->credits_used} ".Str::plural('credit', (int) $run->credits_used)." used. Check the facts before you publish it.");

        return self::SUCCESS;
    }
}
