# huefold/laravel

HueFold in your Laravel app:

- make, edit and export designs with the HueFold API (`Client`),
- let your users connect their own HueFold account to your app (`Connect`),
- receive posts published from HueFold and show them with Blade components,
- let HueFold write the fields of your own article form (`<x-huefold::autopilot>`),
- run HueFold content checks on your pages.

## Install

```bash
composer require huefold/laravel
php artisan migrate            # creates huefold_posts and the package's other tables
```

In HueFold, go to **Settings → Developers → Sites**, add your site as **Laravel**, and give
`https://your-site.com/huefold/webhooks` as its receive address. Then put these in `.env`:

```dotenv
HUEFOLD_SITE_SECRET=whsec_…                         # shown once when you add the site
HUEFOLD_SITE_VERIFICATION=huefold-site-verification=…   # the verification line
HUEFOLD_API_KEY=hf_live_…                           # only for content checks
```

Press **Verify** in HueFold. The package serves `/.well-known/huefold.txt` with the line.

## Show the posts

```php
use HueFold\Laravel\Models\HueFoldPost;

Route::get('/blog/{post}', fn (HueFoldPost $post) => view('blog.show', ['post' => $post]))
    ->where('post', '[a-z0-9-]+');   // the post path you gave HueFold, here /blog/{slug}
```

```blade
{{-- blog/show.blade.php --}}
<head><x-huefold::head :post="$post" /></head>
<body><x-huefold::post :post="$post" /></body>
```

`head` writes the title, meta description, canonical address (your site), robots and JSON-LD.
Unpublished posts keep their row with `status = unpublished`; show a 404 or 410 for them
(`HueFoldPost::live()` lists only live ones).

## What the package does

- `POST /huefold/webhooks` checks `HueFold-Signature` (HMAC-SHA256 of `timestamp.body` with your
  site secret, 5 minutes' tolerance) and refuses anything else with 401. No session or CSRF.
- Applies `post.published`, `post.updated` and `post.unpublished` only when the delivery's
  `sequence` is newer than the one stored, so a late retry never brings an old version back.
- Fires `HueFold\Laravel\Events\PostChanged` after each change (clear caches, ping a sitemap).
- `php artisan huefold:check https://your-site.com/blog/a-post [--add]` runs the content checks
  on a live page; `--add` lists it so duplicate checks compare drafts with it.

The post HTML is rendered by HueFold from the approved Documents release (paragraphs,
headings, lists, quotes, tables, pictures). Pictures are served from HueFold while the post is live.

## The HueFold editor in your forms (0.3.0)

HueFold's document editor ([@huefold/editor](https://www.npmjs.com/package/@huefold/editor)) in
place of a textarea. No API key needed: it runs in the browser.

```blade
<form method="post" action="{{ route('posts.store') }}">
    @csrf
    <x-huefold::editor name="content" :value="old('content', $post->content ?? '')" label="Post content" />
</form>
```

- The textarea stays the form field: the editor writes its HTML into it on every change, so
  validation, `old()` and saving work as with any textarea.
- Content the editor would partly drop (images, embeds, unknown wrappers, classes) keeps the
  plain textarea, with a short note; nothing is changed.
- Options: `toolbar="studio|classic|none"`, `theme="light|dark|auto"`, `:notice="false"`; other
  attributes (`id`, `class`, `required` …) go on the textarea.
- The script and stylesheet load once per page from the package's route `/huefold/editor/…`
  (cached for a year; the URL changes with each release). To serve them yourself, run
  `php artisan vendor:publish --tag=huefold-editor` and set `HUEFOLD_EDITOR_ASSET_URL=/vendor/huefold-editor`.
- Clean the HTML before you show it, as with any rich-text field (for example with
  `mews/purifier`): the editor writes safe markup, but a form can be posted without it.

## Autopilot: HueFold writes your article form (0.6.0)

A person types a topic, sees the price in credits, and HueFold writes every field you listed:
title, slug, body, meta tags, categories. They review the suggestions, tick what they want, and the
form is filled. **Nothing is saved until they press your own Save button**, so your validation,
policies and image handling stay in charge.

```bash
php artisan migrate                                          # adds huefold_autopilot_runs
php artisan huefold:autopilot-config "App\Models\Post"       # prints a starting config block
```

```php
// config/huefold.php
return [
    'autopilot' => [
        'middleware' => ['web', 'auth'],
        'daily_runs' => 100,                       // per person in 24 hours; null for no limit
        'articles' => [
            'post' => [
                'model' => App\Models\Post::class,
                'can' => 'create',                 // policy ability; false allows any signed-in person
                'site' => 'A blog with practical guides for home cooks.',
                'fields' => [
                    'title' => ['type' => 'title', 'max' => 90],
                    'slug' => ['type' => 'slug', 'from' => 'title'],
                    'content' => ['type' => 'html'],
                    'meta_description' => ['type' => 'meta_description', 'max' => 160],
                    'intro' => ['type' => 'text', 'max' => 300, 'instruction' => 'One warm sentence.'],
                ],
                'relations' => [
                    'categories' => ['label' => 'name', 'pick' => 2],   // the column shown to people
                ],
            ],
        ],
    ],
];
```

```blade
<form method="post" action="{{ route('posts.store') }}">
    @csrf
    <x-huefold::autopilot article="post" />
    … your fields: name="title", name="content", name="categories[]" …
</form>
```

- Needs `HUEFOLD_API_KEY` with the `ai:read` and `ai:generate` permissions. The key stays on your
  server; the page only talks to your own routes. Each run spends credits of that key's workspace.
- Field names in the config are the `name` attributes of your form. Types: `title`, `slug`,
  `subtitle`, `html`, `text`, `meta_title`, `meta_description`, `caption`, `keywords`.
- Fields you do not list are never touched, and anything extra in the answer is dropped. Leave out
  publishing switches and authors. Relations only pick rows that exist.
- Fields that already have a value start unticked. A ✨ button beside each field writes just that one.
- It fills plain inputs, the HueFold editor, TinyMCE, selects, Tom Select, Select2 and Choices.js.
  For another widget, listen for `huefold:autopilot-fill` on the field, use `event.detail.value` and
  call `event.preventDefault()`.
- The body comes back as headings, paragraphs, lists, quotes and bold or italic text only. AI can be
  wrong: check facts before you publish, and clean the HTML on save as with any rich-text field.
- For a new text, HueFold reads only the first part of a long existing post (a prompt holds 5,000
  characters). Improve and Translate read all of it.
- Options: `theme="light|dark|auto"`, `title="…"`, `form="#id"` when the panel is outside the form.
- If you cache your config or routes, run `php artisan optimize:clear` after changing the config.

### Improve or translate an article

Choose **Improve what is here** or **Translate what is here** in the panel. A long body is worked on
in parts of about 3,200 characters, up to 12, one generation each; the price covers all of them.
Pictures, tables, embeds, code and anything inside a `<div>` are not sent and stay as they are, and
links keep their address. A part that comes back damaged keeps its old text, and the panel says so.
A translation fills the same form, so open a copy of the article first if you want to keep both.

### Thumbnail

```php
'image' => [
    'field' => 'thumbnail',                    // name of the form's <input type="file">
    'width' => 1200, 'height' => 675, 'max_kb' => 2000,
    'style' => 'Natural photo, daylight.',     // optional
    'model' => null,                           // null = HueFold's default; or name one, such as 'gpt_image_1_mini'
    'template' => [                            // optional: one of your HueFold templates
        'id' => 'tpl_…',
        'slots' => ['headline' => 'title', 'photo' => 'picture'],   // slot => field name, or 'picture'
    ],
],
```

- **Make a picture with AI** spends AI credits; the price is shown first. **Use my HueFold template**
  makes a design and exports it by the rules of your HueFold plan. **Customize in HueFold** opens that
  design (sign in to HueFold with access to the same workspace); **Refresh thumbnail** exports it again.
- For templates the API key also needs permission to use templates, make designs and export them.
- Pick a template whose headline has room for two or three lines. HueFold makes a long title smaller to
  fit its box, down to 40% of the size; **Customize in HueFold** is where to change it.
- The picture goes into your form's own file input, so your upload code runs as always. It is cut to
  your size with PHP's GD extension; without GD it keeps the size HueFold made.

### Check article

Set `'url' => '/blog/{slug}'` to show a **Check article** button: HueFold's content checks on what the
form holds now. It costs no credits and needs the `content-checks:run` permission.

### From the console

```bash
php artisan huefold:article "How to quiet a room" --article=post      # one new draft
php artisan huefold:fill post --field=meta_description                # how many are empty, and the price
php artisan huefold:fill post --field=meta_description --apply        # write and save them
```

`huefold:article` needs `'draft' => ['published_at' => null]` (your own values) in the article's
config, so it can never publish. `--show` prints instead of saving. `huefold:fill` never replaces a
text and does not fill bodies or slugs. Both ask before spending; `--yes` skips the question. They save
through your model, not your controller, so your form's validation does not run.

## Use the HueFold API from your server (0.2.0)

`HueFold\Laravel\Client` calls the developer API with your secret key (`HUEFOLD_API_KEY`).
Apply for API access and make a key under **Settings → Developers → API keys** first.

```php
use HueFold\Laravel\Client;
use HueFold\Laravel\HueFoldException;

$huefold = app(Client::class);

// Find a template, make a design from it, change a text and export it.
$templates = $huefold->templates()->list(['search' => 'bakery sale', 'limit' => 5]);
$design = $huefold->templates()->use($templates['data'][0]['id'], ['title' => 'Weekend sale']);
$context = $huefold->designs()->context($design['id']);           // the element ids
$huefold->designs()->setText($design['id'], 'headline', '20% off this weekend');

$render = $huefold->renders()->create(['design_id' => $design['id'], 'format' => 'png']);
$render = $huefold->renders()->wait($render['id']);                // polls until it is done
$url = $render['output_url'];
```

`wait()` reads the background job, so the key needs the `jobs:read` permission as well as
`renders:read` and `renders:write` (or `ai:generate` for a generation).

| | |
| --- | --- |
| `designs()` | `list`, `get`, `context`, `create`, `applyOperations`, `setText`, `setMedia`, `delete` |
| `templates()` | `list`, `get`, `use` |
| `renders()` | `create`, `get`, `list`, `wait` |
| `ai()` | `models`, `estimate`, `generate`, `get`, `wait` |
| `brandKits()` | `list`, `get` |
| `video()` | clips on a design's timeline (0.7.0): `clips`, `clipsIn`, `add`, `update`, `trim`, `speed`, `volume`, `reorder`, `remove`, `split` |
| `audio()` | a design's soundtrack (0.7.0): `tracks`, `tracksIn`, `add`, `update`, `volume`, `fade`, `reorder`, `remove` |
| `erasers()` `fills()` `headshots()` `detectors()` `cartoons()` | the photo studios (0.7.0), each with `options`, `list`, `create`, `update`, `delete`, `marketplace`, `sell`, plus its own runs |
| `threeD()` | 3D Element Studio (0.7.0): 19 calls, from `options` and `library` to `render`, `build`, `fromPicture` and `place` |
| `motionGraphics()` | 0.7.0: `options`, `list`, `get`, `create`, `update`, `delete`, `marketplace`, `generate`, `place`, `set`, `sell` |
| `stories()` | 0.7.0: `options`, `outline`, `build`, `get`, `media`, `estimateMedia`, `marketplace`, `sell`, and `formats()` |
| `pdfs()` | 0.7.0: `options`, `list`, `get`, `render`, `tool`, `open`, `delete`, `marketplace` |
| `stickyNotes()` | 0.7.0: `options`, `list`, `create`, `update`, `delete`, `papers`, `write`, `place`, `marketplace`, `sell` |
| `boards()` | whiteboards (0.7.0), which save against their own revision: `create`, `get`, `update` |
| `documents()` `sheets()` `presentations()` `notes()` | the writing modes (0.7.0) |

Clips and audio tracks are parts of a design document, so there is no separate video
or audio endpoint: `video()` and `audio()` compile to the same operations the editors
use, and anyone with the design open sees the change live.

```php
$clips = $huefold->video()->clips($designId);
$huefold->video()->trim($designId, $clips[0]['id'], start: 1.5, end: 6.0);
$huefold->audio()->add($designId, ['id' => 'bed', 'src' => $url, 'volume' => 0.4]);
```

A whiteboard is the exception: it keeps its own revision, so `applyOperations` refuses
one and `boards()->update()` takes the revision you read.

A list answers `['data' => […], 'meta' => ['next_cursor' => …, 'has_more' => …]]`; everything
else answers the object itself. A refusal throws `HueFoldException` with HueFold's own
`status`, `errorCode` (for example `insufficient_scope`), `details` and `requestId`.

AI generation spends the workspace's AI credits. Price it first:

```php
$quote = $huefold->ai()->estimate(['mode' => 'image', 'prompt' => 'A loaf of bread on a table']);
// show $quote['credits'] to whoever decides, then:
$generation = $huefold->ai()->wait($huefold->ai()->generate(['mode' => 'image', 'prompt' => 'A loaf of bread on a table'])['id']);
```

A rate limit (429) is always tried again, because a refused request did not run
(`HUEFOLD_RETRIES`, default 2). A gateway error or a network error is tried again only where
a repeat is safe: GET, PUT, DELETE, and `ai()->generate()`, which always carries an
idempotency key, so a retry never generates twice.

## Connect with HueFold: work in your users' own accounts (0.2.0)

With an API key your server works in **your** workspace. To work in the accounts of the people
who use your app, register the app under **Settings → Developers → Apps** in HueFold (this is
in Beta, and available once HueFold has switched it on for outside apps), then:

```dotenv
HUEFOLD_CLIENT_ID=hfapp_…
HUEFOLD_CLIENT_SECRET=hfs_…          # only if you registered the app with a secret
HUEFOLD_REDIRECT_URI=https://your-site.com/huefold/callback   # exactly as registered
```

```php
use HueFold\Laravel\Connect;
use Illuminate\Http\Request;

Route::get('/huefold/connect', fn (Request $request, Connect $huefold) => $huefold->redirect($request));

Route::get('/huefold/callback', function (Request $request, Connect $huefold) {
    $token = $huefold->callback($request);           // checks state and issuer, swaps the code
    $request->user()->update(['huefold_token' => encrypt(json_encode($token->toArray()))]);

    return redirect('/dashboard');
});
```

Later, use HueFold's tools as that person:

```php
use HueFold\Laravel\Token;

$token = Token::fromArray(json_decode(decrypt($user->huefold_token), true));
if ($token->expired()) {
    $token = $huefold->refresh($token->refreshToken);   // save this one: the old refresh token no longer works
    $user->update(['huefold_token' => encrypt(json_encode($token->toArray()))]);
}

$tools = $huefold->mcp($token->accessToken);
$design = $tools->call('create_design', ['title' => 'Made from my app']);
$link = $design['open_url'];                            // opens the design in HueFold
```

- The sign-in uses OAuth 2.1 with PKCE. `callback()` throws `HueFoldException`
  (`state_mismatch`, `issuer_mismatch`, or `access_denied` when the person pressed Cancel).
- While your app is in **Testing**, only members of your own HueFold workspace can connect.
  After HueFold has reviewed it, anyone can.
- HueFold replaces the refresh token on every refresh. Always store the token `refresh()`
  returns; using an old one ends the connection.
- `$tools->tools()` lists the tools this connection may use. `$tools->call()` throws
  `HueFoldException` on a refusal; `invalid_token` means refresh, or ask the person to
  connect again.
- `$huefold->revoke($token->accessToken)` ends the connection, and throws if HueFold did not
  confirm it. The person can also end it in HueFold under Connected apps.
- Keep tokens encrypted, and never send them to the browser.
