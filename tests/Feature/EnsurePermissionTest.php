<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Http\Middleware\EnsurePermission;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Authorization\OrganizationModel;

beforeEach(function (): void {
    $this->user = new GenericUser(['id' => 1]);

    Route::middleware(['api', 'keystone.permission:acme.api.access'])->group(function (): void {
        Route::get('surface', fn (): string => 'in');
        Route::get('surface/users/{user}', fn (User $user): string => 'in');
    });
    Route::middleware('keystone.permission:acme.api.access,acme.mcp.access')->get('both', fn (): string => 'in');
});

it('registers the alias', function (): void {
    expect(Route::getMiddleware()[EnsurePermission::ALIAS] ?? null)->toBe(EnsurePermission::class);
});

it('admits a user who holds the ability globally, and a super-admin', function (): void {
    FakePermissions::install()->grant($this->user, 'acme.api.access')->superAdmin($admin = new GenericUser(['id' => 2]));

    $this->actingAs($this->user)->getJson('surface')->assertOk();
    $this->actingAs($admin)->getJson('surface')->assertOk();
});

it('refuses a user without it, or with another one', function (): void {
    FakePermissions::install()->grant($this->user, 'acme.mcp.access');

    $this->actingAs($this->user)->getJson('surface')->assertForbidden();
    $this->actingAs(new GenericUser(['id' => 2]))->getJson('surface')->assertForbidden();
});

it('refuses an ability held only in a scope', function (): void {
    $organization = new OrganizationModel;
    $organization->forceFill(['id' => 7]);
    FakePermissions::install()->grant($this->user, 'acme.api.access', $organization);

    $this->actingAs($this->user)->getJson('surface')->assertForbidden();
});

it('asks for every ability it lists', function (): void {
    $permissions = FakePermissions::install()->grant($this->user, 'acme.api.access');

    $this->actingAs($this->user)->getJson('both')->assertForbidden();

    $permissions->grant($this->user, 'acme.mcp.access');

    $this->actingAs($this->user)->getJson('both')->assertOk();
});

it('answers a guest 401', function (): void {
    FakePermissions::install();

    $this->getJson('surface')->assertUnauthorized();
});

it('refuses before it looks a record up', function (): void {
    $permissions = FakePermissions::install();

    $this->actingAs($this->user)->getJson('surface/users/99')->assertForbidden();

    $permissions->grant($this->user, 'acme.api.access');

    $this->actingAs($this->user)->getJson('surface/users/99')->assertNotFound();
});

it('asks the gate while no role store is installed', function (): void {
    $this->actingAs($this->user)->getJson('surface')->assertForbidden();

    Gate::define('acme.api.access', fn (GenericUser $user): bool => $user->getAuthIdentifier() === 1);

    $this->actingAs($this->user)->getJson('surface')->assertOk();
    $this->actingAs(new GenericUser(['id' => 2]))->getJson('surface')->assertForbidden();
});
