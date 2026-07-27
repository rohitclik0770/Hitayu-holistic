<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

class CompanySettingsService
{
    private const GROUP = 'company';

    private const KEY = 'profile';

    /**
     * @return array<string, string|null>
     */
    public function data(): array
    {
        $stored = Setting::query()
            ->where('group', self::GROUP)
            ->where('key', self::KEY)
            ->value('value');

        $data = is_array($stored) ? $stored : [];

        return array_replace($this->defaults(), array_intersect_key($data, $this->defaults()));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    public function update(array $data, ?UploadedFile $logo = null, bool $removeLogo = false): array
    {
        $current = $this->data();
        $payload = array_replace($current, [
            'name' => $this->stringOrNull($data['name'] ?? null),
            'legal_name' => $this->stringOrNull($data['legal_name'] ?? null),
            'address' => $this->stringOrNull($data['address'] ?? null),
            'city' => $this->stringOrNull($data['city'] ?? null),
            'state' => $this->stringOrNull($data['state'] ?? null),
            'pincode' => $this->stringOrNull($data['pincode'] ?? null),
            'country' => $this->stringOrNull($data['country'] ?? null),
            'phone' => $this->stringOrNull($data['phone'] ?? null),
            'alternate_phone' => $this->stringOrNull($data['alternate_phone'] ?? null),
            'email' => $this->stringOrNull($data['email'] ?? null),
            'website' => $this->stringOrNull($data['website'] ?? null),
            'gst_number' => $this->stringOrNull($data['gst_number'] ?? null),
            'pan_number' => $this->stringOrNull($data['pan_number'] ?? null),
            'bank_details' => $this->stringOrNull($data['bank_details'] ?? null),
            'terms' => $this->stringOrNull($data['terms'] ?? null),
        ]);

        if ($removeLogo) {
            $this->deleteLogo($payload['logo_path'] ?? null);
            $payload['logo_path'] = null;
        }

        if ($logo instanceof UploadedFile) {
            $this->deleteLogo($payload['logo_path'] ?? null);
            $payload['logo_path'] = $this->storeLogo($logo);
        }

        Setting::query()->updateOrCreate(
            ['group' => self::GROUP, 'key' => self::KEY],
            ['value' => $payload, 'updated_by' => auth()->id()]
        );

        return $payload;
    }

    public function addressLine(array $settings): string
    {
        return trim(implode(', ', array_filter([
            $settings['address'] ?? null,
            $settings['city'] ?? null,
            $settings['state'] ?? null,
            $settings['pincode'] ?? null,
            $settings['country'] ?? null,
        ]))) ?: '-';
    }

    public function logoUrl(array $settings): ?string
    {
        $path = $settings['logo_path'] ?? null;

        return is_string($path) && $path !== '' ? asset($path) : null;
    }

    /**
     * @return array<string, string|null>
     */
    private function defaults(): array
    {
        return [
            'name' => config('app.name') && config('app.name') !== 'Laravel' ? config('app.name') : 'Hitayu Holistic Healthcare',
            'legal_name' => null,
            'address' => null,
            'city' => null,
            'state' => null,
            'pincode' => null,
            'country' => 'India',
            'phone' => null,
            'alternate_phone' => null,
            'email' => null,
            'website' => null,
            'gst_number' => null,
            'pan_number' => null,
            'bank_details' => null,
            'terms' => null,
            'logo_path' => null,
        ];
    }

    private function storeLogo(UploadedFile $logo): string
    {
        $directory = public_path('uploads/company');
        File::ensureDirectoryExists($directory);

        $filename = 'company-logo-'.now()->format('YmdHis').'.'.$logo->getClientOriginalExtension();
        $logo->move($directory, $filename);

        return 'uploads/company/'.$filename;
    }

    private function deleteLogo(?string $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        $absolutePath = public_path($path);

        if (File::exists($absolutePath)) {
            File::delete($absolutePath);
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
