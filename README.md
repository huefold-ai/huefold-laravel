# huefold/laravel

HueFold in your Laravel app:

- make, edit and export designs with the HueFold API (`Client`),
- let your users connect their own HueFold account to your app (`Connect`),
- receive posts published from HueFold and show them with Blade components,
- run HueFold content checks on your pages.

## Install

```bash
composer require huefold/laravel
php artisan migrate            # creates huefold_posts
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
