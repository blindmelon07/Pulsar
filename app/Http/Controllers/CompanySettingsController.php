<?php

namespace App\Http\Controllers;

use App\Services\CompanySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanySettingsController extends Controller
{
    public function __construct(private CompanySettings $settings) {}

    public function edit(): Response
    {
        /** @var array<string, string|null> $defaults */
        $defaults = config('pulsar.company');

        return Inertia::render('settings/company', [
            'company' => $this->settings->all(),
            'defaults' => collect(CompanySettings::FIELDS)->mapWithKeys(fn (string $field): array => [$field => $defaults[$field] ?? null]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'tin' => ['nullable', 'string', 'max:20', 'regex:/^[0-9-]+$/'],
            'rdo' => ['nullable', 'string', 'max:10'],
            'address' => ['nullable', 'string', 'max:255'],
            'zip' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'signatory_name' => ['nullable', 'string', 'max:150'],
            'signatory_title' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
        ], ['tin.regex' => 'Use digits and dashes only, e.g. 123-456-789-000.']);

        $this->settings->update(collect($validated)->only(CompanySettings::FIELDS)->all());

        if ($request->hasFile('logo')) {
            $this->settings->storeLogo($request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            $this->settings->removeLogo();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Company settings saved.']);

        return back();
    }

    /**
     * The company logo, for letterheads and printouts.
     */
    public function logo(): StreamedResponse
    {
        $path = $this->settings->logoPath();
        abort_if($path === null || ! Storage::disk(CompanySettings::LOGO_DISK)->exists($path), 404);

        return Storage::disk(CompanySettings::LOGO_DISK)->response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
