<p align="center">
    <img src="art/icon.png" width="160" alt="Keystone icon">
</p>

# Keystone

The shared, headless runtime for the Refactor Circus package suite.

Keystone has no routes, views or config of its own. It holds the generic base classes, contracts and helpers every package used to copy, so each package works the same way and works without any dashboard. It names no other package of the suite: a package that integrates with a sibling requires it, and a package that adds to every other package does so through the [extension hooks](#extension-hooks).

## Installation

Packages of the suite require it; an application never needs to install it directly.

```bash
composer require refactor-circus/keystone
```

## Describing a package

A package's main service provider extends `PackageServiceProvider`, describes the package once, and registers it before any domain provider:

```php
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

final class ShowroomServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('showroom', 'RefactorCircus\Showroom')
            ->label('Showroom')
            ->server(ShowroomServer::class);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/showroom.php', 'showroom');
        $this->registerPackage();
        $this->app->register(DomainServiceProvider::class);
    }

    public function boot(): void
    {
        $this->registerPolicies();      // showroom.policies
        $this->registerMcpServer();     // showroom.mcp.web / showroom.mcp.local
    }
}
```

Every base class finds its package by namespace, through the `PackageRegistry`, so nothing else is configured per class. The helpers read a config file every package shapes the same way, with its shared sections in this order:

```php
return [
    // ...the package's own sections...
    'routes' => [
        'enabled' => filter_var(env('SHOWROOM_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'showroom',
        'middleware' => ['api', 'auth:api'],
    ],
    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('SHOWROOM_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/showroom',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('SHOWROOM_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'showroom',
        ],
    ],
    'authorization' => [
        'enabled' => filter_var(env('SHOWROOM_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],
    // 'abilities' => [...], only when the package names abilities in config
    'policies' => [/* Model::class => Policy::class */],
];
```

Routes, web MCP and authorization are on by default; local MCP (`php artisan mcp:start showroom`) is on only while `APP_ENV` is `local`. Routes and web MCP run behind `auth:api` and must keep an authentication middleware. A package may add sections of its own, or ones another package it integrates with reads; Keystone leaves them alone.

Keystone reads every switch as a boolean (env strings such as `"false"` read as false) with a hard default for a published config that leaves it out: routes on, web MCP on, local MCP off, authorization on. A missing prefix falls back to the package key, a missing MCP route to `mcp/{key}`, a missing handle to the key, and missing middleware to `api`, `auth:api`. A package reads its own switches the same way with `Package::flag('some.enabled', $default)`.

### Authorization switch

`authorization.enabled` means the same in every package. On (the default), the package's API, MCP tools and hooks check its policies and abilities. Off, every caller passes the package's ability checks, and the request bases let guests through too (`Authorizer::authenticated()` is true for anyone): the route middleware is the only authentication. Turning it off lets every signed-in caller do everything, and it does not make a surface safe for guests: keep an authentication middleware such as `auth:api` on every route and web MCP server whose package has authorization off, as the shared config requires. It suits an operator API or a trusted server-to-server integration (a client-credentials token carries no user), not a public surface.

Read it with `Package::authorizes()` (from a provider, `$this->authorizes()`; from domain code, `app(PackageRegistry::class)->get('showroom')->authorizes()`), which `Authorizer`, the request bases and the MCP bases already use. It also reads a plain `'authorization' => false` from a config published before v2.1, and falls back to the package definition's `authorization()` (true unless the package passes false) when the config says nothing.

### Checking the shape

Every package checks its shipped config from a test:

```php
use RefactorCircus\Keystone\Testing\ConfigShape;

it('follows the suite config pattern', function (): void {
    ConfigShape::assertFollowsSuitePattern('showroom', dirname(__DIR__, 2).'/config/showroom.php');
});
```

Given the file's path, it evaluates the file under a local and a non-local `APP_ENV`; given an array, it checks it against the current one. It fails, naming every departure, unless the shared sections `routes`, `mcp` (with `web` and `local`), `authorization`, `abilities` (when present) and `policies` are present and in that order; routes, web MCP and authorization default to `true`; local MCP defaults to `APP_ENV === 'local'`; the MCP route is `mcp/{key}` and the handle `{key}`; and routes and web MCP middleware include `auth:api`. `ConfigShape::violations()` returns the same list without failing.

## What it provides

| Class | Purpose |
|---|---|
| `Actions\Action` | `execute()` → `protected handle()` base for mutating logic |
| `Data\Data`, `Data\Missing` | An Action's input as a typed, immutable object that validates itself (see below) |
| `Contracts\ActionStartingEvent`, `ActionFinishedEvent`, `ModelLifecycleEvent` | The event contracts every package's events implement. Listen to one to hear every package. |
| `Contracts\ReadActionEvent` | Marks the events of an action that only reads (checking, searching); listeners such as an audit log may skip them whatever their names |
| `Models\Concerns\DispatchesModelEvents` | Maps each Eloquent hook to `Domains\{Domain}\Events\{Entity}{Hook}Event` |
| `Support\ServiceProvider` | Domain provider base: `loadApiRoutesFrom()` (into its own package's API group, or another package's), `keepMorphAliases()` |
| `Support\PackageServiceProvider` | Main provider base, as above |
| `Packages\Package`, `Packages\PackageRegistry` | A package's definition and config switches, and every installed package by key, found by namespace or walked with `each()` |
| `Auth\Authorizer` | The `authorization.enabled` switch (`Package::authorizes()`), Gate checks on models (`can()`) and named abilities in a scope (`allows()`) |
| `Authorization\Contracts\Permissions`, `Roles`, `Scope` | The authorization contract a role store implements, with a Gate fallback (see below) |
| `Http\Middleware\EnsurePermission` | `keystone.permission:{ability}`: closes a whole surface to users who don't hold an ability globally (see [Checking](#checking)) |
| `Http\Requests\Request` | FormRequest with `persist()`, `actor()`, `allows()`, `allowsEach()`; guests get 401, others 403 |
| `Http\Resources\JsonResource`, `Http\Resources\ResourceCollection` | API resources that answer MCP with the HTTP payload: `->toStructuredResponse()` gives `{data, meta?, ...additional}`. Each resource describes its fields in `schema()`, and a tool declares its output with `XResource::structuredSchema()` / `collectionSchema()` |
| `Pagination\Pagination` | How a list pages - `pages()` (with a total), `simple()` (without) or `cursor()` - as one definition: its validation `rules()`, the tool input `schema()`, and the `meta()` its answer carries. `JsonResource::collectionSchema($schema, $pagination)` takes it |
| `Testing\McpTools`, `Testing\Parity`, `Testing\Arch` | Test helpers: call a tool as a client does with its output schema checked, list Actions a surface cannot reach, and the architecture checks every package runs |
| `Testing\ConfigShape` | `assertFollowsSuitePattern($key, $pathOrArray)` and `violations()`: the package's config follows the suite's shared sections and defaults |
| `Testing\StructuredSchema` | `violations($tool->toArray()['outputSchema'], $structuredContent)` lists where a tool's output breaks its declared schema, including fields it doesn't declare. It judges the output's JSON form, as the client receives it (see [Keyed maps](#keyed-maps)) |
| `Mcp\Requests\Request`, `Mcp\Tool`, `Mcp\Server` | The same pattern for MCP; a server serves exactly the tools it declares, and takes the instructions and descriptions other packages set through `Mcp\McpHooks` |
| `Mcp\McpHooks` | The text other packages may change on every package's MCP server (see [Extension hooks](#extension-hooks)) |
| `Exceptions\PackageException` | Base for a package's rule-broken exceptions (409 JSON, MCP error text) |
| `Policies\Policy` | `allowsOn()` defers a child model to its parent's policy, for any signed-in user or a guest; `allowsAbility()` asks the authorization contract |
| `Database\DatabaseGuard` | Keeps a developer's machine and the tests from changing a shared database. Opt-in (see [Safety checks](#safety-checks)) |
| `Http\Fetching\SafeUrlFetcher`, `FetchLimits`, `HostResolver` | Fetches a URL a caller supplied without being sent to an internal address (see [Fetching a URL](#fetching-a-url)) |
| `Mail\MailerDelivery` | Whether a mailer sends what it is given, and an opt-in rule that refuses the ones that do not (see [Mail that is not sent](#mail-that-is-not-sent)) |
| `Testing\FakeHostResolver` | Answers the URL fetcher's host lookups from a list, to pair with `Http::fake()` |
| `Support\Surface` | Which surface a call came through: `api` (a package's JSON API called with a Passport access token, or by a guest), `web` (the same API called by a browser Passport signed in with its `CreateFreshApiToken` cookie), `mcp`, `cli`, `code`, one a package or host names for its routes with `route()`, or one a caller enters around its own calls with `using()` (an agent runtime, say) |

### Keyed maps

A field that is a map of keys to values (labels, field errors, counts) is a JSON object, so declare it `$schema->object()`. PHP encodes an empty array as `[]`, a JSON array, so emit a map that may be empty as `(object) $map` (or `new ArrayObject($map)`): it answers `{}` on HTTP and MCP alike. Lists stay plain arrays.

```php
public function toArray(Request $request): array
{
    return [
        'labels' => (object) $this->labels,   // {} when empty
        'tags' => $this->tags,                 // []
    ];
}
```

`McpTools::call()` and `StructuredSchema::violations()` check that JSON form: an object of any PHP shape matches `object`, a list matches `array`, and an object where a list is declared fails. An empty PHP array still passes as an object, for output written before maps were objects.

## Action input

Actions take their input as a `Data` object rather than an array. A subclass declares its fields as promoted constructor properties and its validation as a static `rules()` method, which may take context:

```php
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Data\Missing;

final readonly class UpdateDashboardData extends Data
{
    public function __construct(
        public string|Missing $name = new Missing,
        public int|Missing $columns = new Missing,
    ) {}

    public static function rules(?DashboardModel $dashboard = null): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'columns' => ['sometimes', 'integer', 'between:1,4'],
        ];
    }
}

$data = UpdateDashboardData::from($request->all(), $dashboard); // validates, or throws ValidationException
app(UpdateDashboardAction::class)->execute($dashboard, $data);
```

- `from()` validates untrusted input against `rules()` and fills each field from its snake_case key (`per_page` → `$perPage`), cast to the field's type: int, float, bool, string, backed enums, dates and nested `Data`. Keys without a rule are dropped.
- A nested `Data` field is built from the parent's validated input without validating again, so the parent's rules cover it: list the nested fields' rules under its key (`address.city`), with `required_with:address` in place of `required` when the field is optional. Input is checked once, and every error comes back together.
- Optional fields of a partial update default to `Missing`, so a field left out stays apart from one set to null: `$data->has('name')`, or `$data->name instanceof Missing`.
- A request that validates first returns the Data's rules from its own `rules()` and builds with `fromValidated($request->validated())`, which fills and casts without checking again, so every error comes back in one response:

  ```php
  public function rules(): array
  {
      return UpdateDashboardData::rules($this->dashboard());
  }

  public function persist(): JsonResponse
  {
      $dashboard = app(UpdateDashboardAction::class)->execute($this->dashboard(), UpdateDashboardData::fromValidated($this->validated()));
      // ...
  }
  ```
- An array field of Data or backed enums is marked `#[ListOf(LineData::class)]` (`Data\Attributes\ListOf`) and built item by item; the parent's rules validate the items (`lines.*.quantity`).
- A field that needs a lookup - a model the input names by id, say - is filled by overriding `prepare()`, which gets the validated input before the fields are filled:

  ```php
  protected static function prepare(array $validated): array
  {
      return [...$validated, 'product' => ProductModel::query()->findOrFail($validated['product_id'])];
  }
  ```
- `toArray()` returns the given fields under their snake_case keys.
- `new` builds one from values the code itself vouches for, without validating.

## Tables

Every table a package creates is named in its `{key}.tables` config, so an application can rename one before migrating. The package extends `Database\Tables` with its config key and defaults:

```php
final class Tables extends \RefactorCircus\Keystone\Database\Tables
{
    protected const string CONFIG = 'acme.tables';

    public const array DEFAULTS = [
        'widgets' => 'acme_widgets',
    ];
}
```

Models return `Tables::name('widgets')` from `getTable()`, and migrations, `Rule::unique`/`exists` and joins use it too, never a literal name. A published config that lists only some tables keeps the defaults for the rest. `Testing\Arch::literalTableNames()` finds literal names left in migrations or code, and `Arch::modelsWithoutPolicies()` finds models missing from `{key}.policies`.

### Database connection

A package can keep its tables on their own connection. `Tables::connection()` reads `{key}.database.connection` (null means the app's default); models, migrations, queries and rules all go through it:

```php
public function getConnectionName(): ?string // on each model
{
    return $this->connection ?? Tables::connection();
}

public function getConnection(): ?string // on each migration
{
    return Tables::connection();
}

Tables::db()->transaction(fn () => ...);           // not DB::transaction()
Rule::exists(Tables::qualified('widgets'), 'id'); // "{connection}.{table}"
```

`Arch::defaultConnectionUses()` finds code still reaching the default connection through `DB::` or an injected connection. Joins and `whereHas` against host models (users, teams) only work while both sit on the same database.

## Extension hooks

A package can add to every other package from the outside, without any of them naming it: a route in each package's API, its own server instructions and tool descriptions. A package's MCP server serves exactly the tools it declares: no hook adds a tool to another package's server. A sibling package that offers a tool for every package ships it as a class, and each package that wants it declares it in its own `TOOLS`. The package that does so requires Keystone (and nothing it extends) and fills these hooks from its provider's `boot()`:

- `PackageRegistry::each($callback)` calls `$callback(Package $package)` for every package already registered, in registration order, then once for each package registered later under a new key. Callbacks run in the order they were added. Registering a package again under an existing key replaces it without calling them again.
- `Package::routePrefix()` (`routes.prefix`, else the key; `''` mounts at the root), `Package::routeMiddleware()` (`routes.middleware` when it is a list of strings, else `api`, `auth:api`) and `Package::tools()` (the class strings in the package server's `TOOLS`, else `[]`) describe a package to code outside it.
- `loadApiRoutesFrom($routes, $package)` on `Support\ServiceProvider` loads routes into another package's API group: its `routePrefix()`, its `routeMiddleware()` and its `{key}.` name prefix. Nothing loads while that package's `routes.enabled` is off or routes are cached, and a package registered after routes are loaded or cached gets none from that call. Without `$package` it loads into the provider's own package, as before.
- `Mcp\McpHooks`, one shared instance, which changes text, never capabilities:
  - `instructions(fn (Package $package): ?string)`: the first non-null answer, in registration order, replaces the server's declared instructions.
  - `description(fn (Tool $tool, Package $package): ?string)`: the first non-null answer, in registration order, replaces a Keystone `Mcp\Tool`'s declared description.
  - A server or tool no registered package owns never asks the callbacks. A callback that throws is reported, and the server serves its declared instructions or description.
- `Surface::entered()` is the innermost surface entered with `enter()` or `using()`, or null when none is (a surface that only comes from the route name, the console or the `code` fallback is not entered). An MCP request runs as `Surface::entered() ?? 'mcp'`, so a caller running package tools in process, such as an agent runtime, records its own surface.
- `McpTools::call($server, $tool)` takes a tool instance as well as a class string, on plain and tool search servers alike, so a test can call a tool its server declares as an instance.

One provider adds `GET {prefix}/reports` to every package and publishes its own instructions for their servers:

```php
use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

final class ReportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $packages = $this->app->make(PackageRegistry::class);

        // {key}.reports, behind each package's own prefix and middleware
        $packages->each(fn (Package $package) => $this->loadApiRoutesFrom(
            fn () => Route::get('reports', ReportController::class)->name('reports')->defaults('package', $package->key),
            $package,
        ));

        // published instructions for every package's MCP server
        $this->app->make(McpHooks::class)->instructions(
            fn (Package $package): ?string => config("reports.instructions.{$package->key}"),
        );
    }
}
```

A package that wants a sibling's tool declares it on its own server, and its tests call it like any other:

```php
public const array TOOLS = [ListProductsTool::class, ShowroomReportTool::class];

McpTools::call(ShowroomServer::class, ShowroomReportTool::class)->assertOk();
```

Keep in mind:

- Callbacks run on every request: instructions once per MCP request, descriptions on every `tools/list`, once per tool. Nothing is memoized, so keep them cheap; a callback that queries the database costs a query per call.
- A description callback must not call `$tool->description()`: that asks the callbacks again and recurses. Use `$tool->name()`.
- Pair every `enter()` with `leave()`, and prefer `using()`, which leaves even when its callback throws. A surface left entered in a long-lived process stamps every later MCP request with it.
- `each()` callbacks capture the package key, as above, and resolve the `Package` through `PackageRegistry` when they need it later, rather than holding the instance: a package replaced under the same key does not reach them again.

## Authorization

Packages never ask each other who may do what. They ask a contract Keystone defines, and a role store (or nothing) answers it:

- `Authorization\Contracts\Permissions`: `allows($user, $ability, $scope = null)`, `scopesWith($user, $ability, $scopeType)` (the scope keys a list is limited to; null means not limited), `abilities($user, $scope = null)` (null means the implementation cannot list them), `isSuperAdmin($user)` and `forget($user = null)`. `Permissions::SUPER_ADMIN` is `super-admin`.
- `Authorization\Contracts\Roles`: `available()`, `exists()`, `assign()`, `revoke()` (roles held in exactly that scope), `revokeEverywhere()`, `of()` and `holders($ability)`.
- `Authorization\Contracts\Scope`: implemented by the Eloquent models permissions are scoped to. `parentScope()` names the scope whose grants also apply (a team's organization) and `grantsByItself($user, $ability)` is the scope's own rule (an organization's owner). Every implementation honours both; `ScopeChain::of($scope)` walks a scope and its parents.

A `$scope` is null (global), a `Scope`, or any Eloquent model, which then has no parents.

### Defaults

With no role store installed, Keystone binds `Permissions` to `GatePermissions` and `Roles` to `NullRoles`:

- `GatePermissions` asks the host's Gate: an ability defined with `Gate::define()` (or a `Gate::before()` callback) decides, an undefined one is refused, and so is a guest unless the host's gate lets guests in. A `Scope` that grants the ability by itself, or any of its parents, allows it first. `isSuperAdmin()` asks the Gate for `super-admin`, `scopesWith()` is null when the ability is allowed with no scope and `[]` otherwise, and `abilities()` is null. A `Gate::before()` callback that asks `allows()` again for the same check gets false rather than a loop.
- `NullRoles` stores nothing: `available()`, `exists()` and `assign()` are false, `of()` and `holders()` are empty.

### A role store

A role store replaces the defaults by binding the contracts in its provider's `register()`. Keystone binds with `singletonIf()`, so `singleton()` wins whichever provider registers first; use `scoped()` when the implementation memoizes per request:

```php
public function register(): void
{
    $this->app->scoped(Permissions::class, RolePermissions::class);
    $this->app->singleton(Roles::class, RoleStore::class);
}
```

A package that adds a rule to every check, without being the store, decorates the binding with `extend()`. Laravel keeps the decorator when a role store rebinds later:

```php
$this->app->extend(Permissions::class, fn (Permissions $permissions) => new BlockWhileImpersonating($permissions));
```

### Abilities

Packages describe the abilities they check from their provider's `boot()`, so a role store can list them and seed its default roles:

```php
app(Abilities::class)
    ->define('acme.widgets.view', 'View widgets', grantTo: ['admin', 'member'])
    ->define('acme.widgets.edit', 'Edit widgets', grantTo: ['admin']);
```

`Abilities::define()` refuses a name defined twice, an empty one or one with whitespace. `has()` and `all()` (sorted by ability) read the registry.

### Checking

`Authorizer::can($user, $ability, $model)` asks the Gate about a model, so the package's policy decides; it is unchanged. `Authorizer::allows($user, $ability, $scope)` asks the bound `Permissions` about a named ability, and like `can()` is true while the package's `authorization.enabled` key is off. A policy method asks the contract through `Policy::allowsAbility($user, $ability, $scope)`, for guests too:

```php
final class WidgetPolicy extends Policy
{
    public function update(?Authenticatable $user, Widget $widget): bool
    {
        return $this->allowsAbility($user, 'acme.widgets.edit', $widget->organization);
    }
}
```

So `can()` reaches the policy and the policy reaches the contract; neither helper calls the other, and `allowsOn()` keeps deferring a child model to its parent's policy.

To close a whole surface, such as an API or an MCP server, put `keystone.permission` after the authentication middleware:

```php
'middleware' => ['api', 'auth:api', 'keystone.permission:acme.api.access'],
```

The user must hold the ability globally: one held only in an organization or a team is refused. Several abilities, separated by commas, must all be held. A guest gets a 401 and anyone else a 403, both before route model binding, so a refused user cannot tell which records exist. (Laravel's `can` runs after it.) The policies still decide each action.

### Testing

`Testing\FakePermissions` and `Testing\FakeRoles` keep grants and roles in memory. `install()` binds each in place of the defaults, and they work together in either order:

```php
FakePermissions::install()
    ->grant($user, 'acme.widgets.view')
    ->grant($user, 'acme.widgets.edit', $organization)
    ->superAdmin($admin);

FakeRoles::install()
    ->define('owner', ['acme.teams.manage'], Organization::class)
    ->assign($user, 'owner', $organization);
```

A global grant or role applies in every scope, one in a scope applies in its child scopes, `grantsByItself()` is honoured, and a guest may do nothing. `FakePermissions` never asks the Gate.

## Safety checks

Keystone ships three checks for the host. None does anything until the host calls it; turn on the first two from a service provider:

```php
use RefactorCircus\Keystone\Database\DatabaseGuard;
use RefactorCircus\Keystone\Mail\MailerDelivery;

public function register(): void
{
    $this->app->make(DatabaseGuard::class)->allowHosts(['mysql'])->enforce();
    $this->app->make(MailerDelivery::class)->enforce();
}
```

### Shared databases

In `local` and `testing`, `DatabaseGuard` calls a connection **shared** when a host it uses is not this machine. A sqlite database, a socket, `localhost`, `127.0.0.1`, `::1` and the hosts passed to `allowHosts()` (whole names, no wildcards) are this machine. The connection's `url` and its `read`, `write` and `direct` hosts all count. A tunnel on `127.0.0.1` looks like this machine.

| Environment | A shared connection | Commands |
|---|---|---|
| `local` | Opens every session read-only (MySQL, MariaDB, PostgreSQL). SQL Server has no such session, so it is refused | `db:seed`, `db:wipe`, `migrate`, `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `migrate:rollback` are refused against it, named with `--database` or the default |
| `testing` | Is never connected to | The same |
| any other | Is left alone | `db:seed` and every one of those except plain `migrate` are refused on every connection |

`isShared($connection)` answers for a connection name or its configuration. The guard sits on Laravel's connectors for those four drivers, so a driver added with `DB::extend()` is not covered. A PostgreSQL pooler in transaction mode does not keep session settings; point a local connection at the server itself.

The read-only session stops mistakes, not intent: a session can set itself writable again. Give people a read-only database user where it matters.

### Mail that is not sent

The `log` and `array` transports keep a message and report it sent, and so does a `failover` or `roundrobin` mailer that hands to one, as Laravel's stock `failover` does. `MailerDelivery::enforce()` makes sending through any of them throw `UndeliverableMailerException` in `production`, or in the environments passed to it. `delivers($mailer)` and `firstNonDelivering($mailer)` answer for a mailer at any time.

### Fetching a URL

`SafeUrlFetcher` fetches a URL someone else supplied:

```php
use RefactorCircus\Keystone\Exceptions\UrlFetchException;
use RefactorCircus\Keystone\Http\Fetching\FetchLimits;
use RefactorCircus\Keystone\Http\Fetching\SafeUrlFetcher;

try {
    $fetched = app(SafeUrlFetcher::class)->fetch($url, new FetchLimits(maxBytes: 5 * 1024 * 1024));
} catch (UrlFetchException $e) {
    // $e->failure is Refused, Failed, TooLarge or TooManyRedirects
}

$fetched->body;
```

It looks the host up once, refuses it unless every address it answers with is public, and pins the connection to the address it checked, so a second lookup cannot answer differently. Private, reserved, link-local, multicast and cloud metadata addresses are refused, and so are IPv6 addresses that carry an IPv4 one. Each redirect is checked and pinned the same way. The size cap stops the transfer, and the timeout covers the whole fetch.

By default only `https` on port 443 is allowed; `FetchLimits` takes other schemes and ports. A third argument to `fetch()`, a closure given each URL before it is connected, can refuse more by throwing. A configured HTTP proxy is not used, since it would look the host up itself. The declared MIME type is the server's word, not proof of what the body is.

In tests, bind `Testing\FakeHostResolver` to `HostResolver` next to `Http::fake()`.

## Testing

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
