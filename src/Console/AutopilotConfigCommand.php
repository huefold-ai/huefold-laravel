<?php

namespace HueFold\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;

/** Prints a starting block for huefold.autopilot.articles from a model's table. It changes no file. */
class AutopilotConfigCommand extends Command
{
    protected $signature = 'huefold:autopilot-config {model : The model class, for example "App\Models\Post"}';

    protected $description = 'Print a starting Autopilot config for one of your models';

    private const COLUMNS = [
        'title' => ['title', 'headline', 'name'],
        'slug' => ['slug'],
        'subtitle' => ['subtitle', 'heading_subtitle', 'excerpt', 'summary', 'standfirst'],
        'html' => ['content', 'body', 'html'],
        'meta_title' => ['meta_title', 'seo_title'],
        'meta_description' => ['meta_description', 'seo_description'],
        'keywords' => ['meta_keywords', 'keywords'],
    ];

    public function handle(): int
    {
        $class = ltrim((string) $this->argument('model'), '\\');
        if (! is_subclass_of($class, Model::class)) {
            $this->error("{$class} is not an Eloquent model.");

            return self::FAILURE;
        }
        $model = new $class;
        $columns = Schema::connection($model->getConnectionName())->getColumnListing($model->getTable());

        $lines = ["'".Str::snake(class_basename($class))."' => [", "    'model' => \\{$class}::class,", "    'can' => 'create',", "    'site' => 'Say in one sentence what this website is about.',", "    'fields' => ["];
        foreach ($columns as $column) {
            $type = collect(self::COLUMNS)->search(fn (array $names): bool => in_array($column, $names, true)) ?: (str_ends_with($column, 'caption') ? 'caption' : null);
            if ($type !== null) {
                $lines[] = "        '{$column}' => ['type' => '{$type}'],";
            }
        }
        $lines[] = '    ],';
        $relations = $this->relations($model);
        if ($relations !== []) {
            $lines[] = "    'relations' => [";
            foreach ($relations as $name => $label) {
                $lines[] = "        '{$name}' => ['label' => '{$label}', 'pick' => 3],";
            }
            $lines[] = '    ],';
        }
        $picture = array_values(array_intersect(['featured', 'featured_image', 'thumbnail', 'image', 'cover', 'cover_image'], $columns))[0] ?? null;
        $draft = array_filter(['published_at' => 'null', 'active' => 'false', 'is_published' => 'false', 'status' => "'draft'"], fn (string $column): bool => in_array($column, $columns, true), ARRAY_FILTER_USE_KEY);
        $lines[] = '    // Optional:';
        $lines[] = "    // 'image' => ['field' => '".($picture ?? 'thumbnail')."', 'width' => 1200, 'height' => 675],";
        $lines[] = "    // 'url' => '/blog/{slug}',";
        $lines[] = "    // 'draft' => [".implode(', ', array_map(fn (string $column, string $value): string => "'{$column}' => {$value}", array_keys($draft), $draft)).'],';
        $lines[] = '],';

        $this->line("// config/huefold.php → 'autopilot' => ['articles' => [ … ]]");
        $this->line(implode("\n", $lines));
        $this->newLine();
        $this->line('Remove what Autopilot should not write. Fields you leave out are never touched.');

        return self::SUCCESS;
    }

    /**
     * Many-to-many relations with a title or name to choose by, but not to users: who wrote an
     * article is not for an AI to say. Only methods whose own code says belongsToMany are called.
     *
     * @return array<string, string>
     */
    private function relations(Model $model): array
    {
        $relations = [];
        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $model::class || $method->isStatic() || $method->getNumberOfParameters() > 0 || ! $method->getFileName()) {
                continue;
            }
            $code = implode('', array_slice(file($method->getFileName()) ?: [], $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
            if (! preg_match('/return\s+\$this\s*->\s*belongsToMany\s*\(/', $code)) {
                continue;
            }
            $related = $model->{$method->getName()}()->getRelated();
            if ($related instanceof \Illuminate\Contracts\Auth\Authenticatable) {
                continue;
            }
            $columns = Schema::connection($related->getConnectionName())->getColumnListing($related->getTable());
            $label = array_values(array_intersect(['title', 'name', 'label'], $columns))[0] ?? null;
            if ($label !== null) {
                $relations[$method->getName()] = $label;
            }
        }

        return $relations;
    }
}
