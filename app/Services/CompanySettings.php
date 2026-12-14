<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Company (employer) details: values saved on the settings page override config('pulsar.company'), which comes
 * from the COMPANY_* environment variables. Cached until the next save.
 *
 * @phpstan-type Company array{name: string, tin: string|null, rdo: string|null, address: string|null, zip: string|null, phone: string|null, email: string|null, signatory_name: string|null, signatory_title: string|null, logo_url: string|null}
 */
class CompanySettings
{
    /**
     * Editable fields, in form order.
     */
    public const FIELDS = ['name', 'tin', 'rdo', 'address', 'zip', 'phone', 'email', 'signatory_name', 'signatory_title'];

    public const LOGO_DISK = 'local';

    private const CACHE_KEY = 'settings.company';

    /**
     * @return Company
     */
    public function all(): array
    {
        /** @var array<string, string|null> $saved */
        $saved = Cache::rememberForever(self::CACHE_KEY, fn (): array => Setting::query()
            ->where('key', 'like', 'company.%')
            ->pluck('value', 'key')
            ->mapWithKeys(fn (?string $value, string $key): array => [substr($key, 8) => $value])
            ->all());

        /** @var array<string, string|null> $defaults */
        $defaults = config('pulsar.company');
        $company = [];

        foreach (self::FIELDS as $field) {
            $value = $saved[$field] ?? $defaults[$field] ?? null;
            $company[$field] = $value === '' ? null : $value;
        }

        $company['name'] ??= (string) config('app.name');
        $company['logo_url'] = isset($saved['logo_path']) && $saved['logo_path'] !== ''
            ? route('company-logo', ['v' => substr(md5($saved['logo_path']), 0, 8)], absolute: false)
            : null;

        /** @var Company $company */
        return $company;
    }

    public function name(): string
    {
        return $this->all()['name'];
    }

    /**
     * @param  array<string, string|null>  $data  values for FIELDS; a blank value falls back to the .env default
     */
    public function update(array $data): void
    {
        DB::transaction(function () use ($data): void {
            foreach (self::FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $this->put("company.{$field}", $data[$field] === null || trim($data[$field]) === '' ? null : trim($data[$field]));
                }
            }
        });

        Cache::forget(self::CACHE_KEY);
    }

    public function storeLogo(UploadedFile $file): void
    {
        $old = $this->logoPath();
        $path = $file->storeAs('company', 'logo-'.now()->format('YmdHis').'.'.$file->extension(), self::LOGO_DISK);
        $this->put('company.logo_path', $path === false ? null : $path);

        if ($old !== null && $old !== $path) {
            Storage::disk(self::LOGO_DISK)->delete($old);
        }

        Cache::forget(self::CACHE_KEY);
    }

    public function removeLogo(): void
    {
        $old = $this->logoPath();
        $this->put('company.logo_path', null);

        if ($old !== null) {
            Storage::disk(self::LOGO_DISK)->delete($old);
        }

        Cache::forget(self::CACHE_KEY);
    }

    public function logoPath(): ?string
    {
        $path = Setting::query()->where('key', 'company.logo_path')->value('value');

        return is_string($path) && $path !== '' ? $path : null;
    }

    /**
     * Save one setting only when it changed, so the audit log records real changes.
     */
    private function put(string $key, ?string $value): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);

        if ($setting->exists && $setting->value === $value) {
            return;
        }

        $setting->value = $value;
        $setting->save();
    }
}
