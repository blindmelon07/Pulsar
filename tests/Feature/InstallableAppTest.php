<?php

use App\Enums\Role;
use App\Models\Agent;
use App\Models\User;

it('opens the installed app on the right home screen for each person', function () {
    $this->get(route('home'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('home'))->assertRedirect(route('dashboard', absolute: false));

    $agent = userWithRole(Role::Agent);
    Agent::factory()->create(['user_id' => $agent->id]);
    $this->actingAs($agent)->get(route('home'))->assertRedirect(route('field.home', absolute: false));
});

it('links the app manifest and phone app tags on business pages', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.json">', false)
        ->assertSee('<meta name="apple-mobile-web-app-capable" content="yes">', false);
});

it('ships a manifest that phones accept as an installable app', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toMatchArray(['display' => 'standalone', 'start_url' => '/?source=app', 'scope' => '/'])
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and(collect($manifest['icons'])->pluck('purpose')->all())->toContain('maskable');

    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }
});
