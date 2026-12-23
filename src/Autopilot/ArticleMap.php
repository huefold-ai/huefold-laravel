<?php

namespace HueFold\Laravel\Autopilot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One entry of huefold.autopilot.articles: which fields of the site's own model Autopilot may
 * write, and which relations it may choose from. Anything not listed is never written.
 */
final class ArticleMap
{
    /** Field type → the most characters its text may have when the config gives no `max`. */
    public const TYPES = [
        'title' => 120, 'slug' => 160, 'subtitle' => 250, 'html' => 60000, 'text' => 1000,
        'meta_title' => 60, 'meta_description' => 160, 'caption' => 200, 'keywords' => 250,
    ];

    /** Relation options offered to the AI: a longer list is cut, because the prompt has a limit. */
    private const MAX_OPTIONS = 80;

    private const MAX_OPTION_CHARACTERS = 900;

    /** @param array<string, mixed> $config */
    private function __construct(public readonly string $name, private readonly array $config) {}

    public static function find(string $name): ?self
    {
        $config = ((array) config('huefold.autopilot.articles', []))[$name] ?? null;

        return is_array($config) ? new self($name, $config) : null;
    }

    /** For a page author's mistake in Blade: say what is wrong instead of an empty panel. */
    public static function findOrExplain(string $name): self
    {
        $map = self::find($name) ?? throw new InvalidArgumentException("huefold.autopilot.articles.{$name} is not in config/huefold.php. `php artisan huefold:autopilot-config` prints a starting block.");
        $map->model();
        $map->fields();

        return $map;
    }

    /** Whether the signed-in person may use Autopilot for this model (`can`: a policy ability, or false for "any signed-in person"). */
    public function allowed(): bool
    {
        $ability = $this->config['can'] ?? 'create';

        return $ability === false || Gate::allows((string) $ability, $this->modelClass());
    }

    /** @return class-string<Model> */
    public function modelClass(): string
    {
        $class = $this->config['model'] ?? null;
        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            throw new InvalidArgumentException("huefold.autopilot.articles.{$this->name}.model must be an Eloquent model.");
        }

        return $class;
    }

    public function model(): Model
    {
        return new ($this->modelClass());
    }

    public function site(): string
    {
        return Str::limit(trim((string) ($this->config['site'] ?? config('app.name'))), 400, '');
    }

    public function language(): string
    {
        return Str::limit((string) ($this->config['language'] ?? app()->getLocale()), 40, '');
    }

    public function textModel(): ?string
    {
        return ($this->config['text_model'] ?? null) ?: null;
    }

    /** @return array<string, array{type: string, max: int, label: string, from: string, instruction: string}> */
    public function fields(): array
    {
        $fields = [];
        foreach ((array) ($this->config['fields'] ?? []) as $name => $field) {
            $type = (string) ($field['type'] ?? 'text');
            if (! isset(self::TYPES[$type])) {
                throw new InvalidArgumentException("huefold.autopilot.articles.{$this->name}.fields.{$name}: unknown type '{$type}'. Use one of ".implode(', ', array_keys(self::TYPES)).'.');
            }
            $fields[$name] = [
                'type' => $type,
                'max' => max(1, (int) ($field['max'] ?? self::TYPES[$type])),
                'label' => (string) ($field['label'] ?? Str::headline($name)),
                'from' => (string) ($field['from'] ?? 'title'),
                'instruction' => Str::limit(trim((string) ($field['instruction'] ?? '')), 300, ''),
            ];
        }

        return $fields;
    }

    /** @return array<string, array{label: string, option_label: string, pick: int}> */
    public function relations(): array
    {
        $relations = [];
        foreach ((array) ($this->config['relations'] ?? []) as $name => $relation) {
            $relations[$name] = [
                'label' => (string) ($relation['title'] ?? Str::headline($name)),
                'option_label' => (string) ($relation['label'] ?? 'name'),
                'pick' => max(1, min(20, (int) ($relation['pick'] ?? 3))),
            ];
        }

        return $relations;
    }

    /**
     * What a relation offers: id → label, only rows that exist now. The same list goes to the AI
     * and checks its answer.
     *
     * @return array<int|string, string>
     */
    public function options(string $relation): array
    {
        $label = $this->relations()[$relation]['option_label'];
        $related = $this->model()->{$relation}()->getRelated();
        $options = [];
        $length = 0;
        foreach ($related->newQuery()->orderBy($label)->limit(self::MAX_OPTIONS)->pluck($label, $related->getKeyName()) as $id => $text) {
            $text = Str::limit(trim((string) preg_replace('/[\s=;]+/u', ' ', strip_tags((string) $text))), 60, '');
            $length += mb_strlen($id.$text) + 3;
            if ($length > self::MAX_OPTION_CHARACTERS) {
                break;
            }
            if ($text !== '') {
                $options[$id] = $text;
            }
        }

        return $options;
    }

    /**
     * The article's picture (`image`), or null when the site did not set it up.
     *
     * @return array{field: string, width: int, height: int, max_kb: int, model: ?string, style: string, template: ?array{id: string, slots: array<string, string>}}|null
     */
    public function image(): ?array
    {
        $image = $this->config['image'] ?? null;
        if (! is_array($image) || empty($image['field'])) {
            return null;
        }
        $template = (array) ($image['template'] ?? []);

        return [
            'field' => (string) $image['field'],
            'width' => max(64, min(4096, (int) ($image['width'] ?? 1200))),
            'height' => max(64, min(4096, (int) ($image['height'] ?? 675))),
            'max_kb' => max(50, (int) ($image['max_kb'] ?? 2000)),
            'model' => ($image['model'] ?? null) ?: null,
            'style' => Str::limit(trim((string) ($image['style'] ?? '')), 300, ''),
            'template' => empty($template['id']) ? null : ['id' => (string) $template['id'], 'slots' => array_map('strval', (array) ($template['slots'] ?? []))],
        ];
    }

    /** Values that make a new article a draft (`draft`), or null: then the console may not make one. */
    public function draft(): ?array
    {
        $draft = $this->config['draft'] ?? null;

        return is_array($draft) && $draft !== [] ? $draft : null;
    }

    /** The article's address for the content checks (`url`, such as '/blog/{slug}'), or null when they are not set up. */
    public function urlFor(string $slug): ?string
    {
        $pattern = $this->config['url'] ?? null;

        return is_string($pattern) && $pattern !== '' ? url(str_replace('{slug}', rawurlencode($slug !== '' ? $slug : 'new-article'), $pattern)) : null;
    }

    /** The first field of a type, by name. */
    public function fieldOf(string $type): ?string
    {
        foreach ($this->fields() as $name => $field) {
            if ($field['type'] === $type) {
                return $name;
            }
        }

        return null;
    }

    /**
     * What the panel's script needs: addresses, the form token and the fields. No key, no model name.
     *
     * @return array<string, mixed>
     */
    public function forPage(?string $form): array
    {
        $fields = [];
        foreach ($this->fields() as $name => $field) {
            $fields[] = ['name' => $name, 'label' => $field['label'], 'type' => $field['type'], 'kind' => $field['type'] === 'html' ? 'html' : 'text'];
        }
        foreach ($this->relations() as $name => $relation) {
            $fields[] = ['name' => $name, 'label' => $relation['label'], 'type' => 'relation', 'kind' => 'ids'];
        }

        return [
            'quote' => route('huefold.autopilot.quote', ['article' => $this->name]),
            'runs' => route('huefold.autopilot.runs', ['article' => $this->name]),
            'check' => $this->urlFor('') !== null ? route('huefold.autopilot.check', ['article' => $this->name]) : null,
            'pictures' => $this->image() !== null ? route('huefold.autopilot.pictures', ['article' => $this->name]) : null,
            'picture' => $this->image() === null ? null : [
                'field' => $this->image()['field'],
                'template' => $this->image()['template'] !== null,
                'template_picture' => in_array('picture', $this->image()['template']['slots'] ?? [], true),
            ],
            'token' => csrf_token(),
            'form' => $form,
            'fields' => $fields,
        ];
    }

    /** A slug nobody uses yet (rows in the trash count), or the current one when it already fits. */
    public function uniqueSlug(string $field, string $text, string $current = ''): string
    {
        $max = $this->fields()[$field]['max'];
        $base = rtrim(Str::limit(Str::slug($text), $max - 4, ''), '-');
        if ($base === '') {
            return '';
        }
        $slug = $base;
        for ($i = 2; $slug !== $current && $this->model()->newQueryWithoutScopes()->where($field, $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
