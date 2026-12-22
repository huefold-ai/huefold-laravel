<?php

namespace HueFold\Laravel\Console;

use HueFold\Laravel\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** php artisan huefold:check https://example.com/blog/a-post */
class CheckCommand extends Command
{
    protected $signature = 'huefold:check {url : A page of this site} {--add : Also list it for duplicate checks}';

    protected $description = 'Run HueFold content checks (thin, duplicate, writing) on one of your pages';

    public function handle(Client $client): int
    {
        $url = (string) $this->argument('url');
        $html = Http::timeout(30)->get($url)->throw()->body();
        preg_match('#<title[^>]*>(.*?)</title>#is', $html, $title);
        preg_match('#<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)#i', $html, $description);
        $report = $client->check(array_filter([
            'title' => html_entity_decode(trim($title[1] ?? $url)),
            'description' => isset($description[1]) ? html_entity_decode($description[1]) : null,
            'html' => $html,
            'url' => $url,
        ]));
        foreach ($report['checks'] ?? [] as $check) {
            $this->line(sprintf('[%s] %s: %s', strtoupper($check['status']), $check['label'], $check['summary']));
            foreach ($check['notes'] ?? [] as $note) {
                $this->line('    - '.$note);
            }
        }
        if ($this->option('add')) {
            $client->addPage($url, $html);
            $this->info('Listed for duplicate checks.');
        }

        return ($report['status'] ?? 'pass') === 'fail' ? self::FAILURE : self::SUCCESS;
    }
}
