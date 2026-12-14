<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Setting;
use App\Services\CompanySettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
    config(['pulsar.company.tin' => '000-000-000-000', 'pulsar.company.address' => 'From the env file']);
});

it('saves company details over the .env defaults and falls back to them when cleared', function () {
    $this->actingAs($this->admin)->post(route('settings.company.update'), [
        'name' => 'Triple E Trading', 'tin' => '123-456-789-000', 'address' => '', 'signatory_name' => 'Ana Cruz',
    ])->assertSessionHasNoErrors();

    $company = app(CompanySettings::class)->all();
    expect($company['name'])->toBe('Triple E Trading')
        ->and($company['tin'])->toBe('123-456-789-000')
        ->and($company['address'])->toBe('From the env file')
        ->and($company['signatory_name'])->toBe('Ana Cruz');

    $this->actingAs($this->admin)->post(route('settings.company.update'), ['tin' => ''])->assertSessionHasNoErrors();
    expect(app(CompanySettings::class)->all()['tin'])->toBe('000-000-000-000');

    expect(AuditLog::query()->where('auditable_type', 'setting')->where('auditable_id', Setting::query()->where('key', 'company.tin')->value('id'))->count())->toBe(2);

    $this->actingAs($this->admin)->post(route('settings.company.update'), ['tin' => 'ABC'])->assertSessionHasErrors(['tin']);
});

it('uploads, serves and removes the company logo, and prints it on certificates', function () {
    Storage::fake('local');

    $this->actingAs($this->admin)->post(route('settings.company.update'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 80)])
        ->assertSessionHasNoErrors();

    $path = app(CompanySettings::class)->logoPath();
    Storage::disk('local')->assertExists($path);
    $logoUrl = app(CompanySettings::class)->all()['logo_url'];
    expect($logoUrl)->toStartWith('/company-logo?v=');

    $this->actingAs($this->admin)->get($logoUrl)->assertOk();
    $this->actingAs($this->admin)->get(route('employees.certificate', Employee::factory()->create()))
        ->assertInertia(fn ($page) => $page->where('company.logo_url', $logoUrl));

    $this->actingAs($this->admin)->post(route('settings.company.update'), ['remove_logo' => true])->assertSessionHasNoErrors();

    Storage::disk('local')->assertMissing($path);
    expect(app(CompanySettings::class)->all()['logo_url'])->toBeNull();
    $this->actingAs($this->admin)->get(route('company-logo'))->assertNotFound();
});

it('lets only users with the settings permission edit company settings', function () {
    $this->actingAs($this->admin)->get(route('settings.company.edit'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/company')->where('defaults.tin', '000-000-000-000'));

    $manager = userWithRole(Role::Manager);
    $this->actingAs($manager)->get(route('settings.company.edit'))->assertForbidden();
    $this->actingAs($manager)->post(route('settings.company.update'), ['name' => 'Hacked'])->assertForbidden();
});
