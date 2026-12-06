<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CompanySettingController extends Controller
{
    public function show()
    {
        // Re-read so column defaults are present on a just-created row.
        $setting = CompanySetting::current()->refresh();

        return response()->json($setting->toArray() + [
            // What printing uses when no address is saved; shown as the field's placeholder.
            'label_printer_default_host' => parse_url(config('services.label_printer.url'), PHP_URL_HOST),
        ]);
    }

    public function updateLabelPrinter(Request $request)
    {
        // IP or hostname, optionally with a port. No scheme or path.
        $host = ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+(:\d{1,5})?$/'];
        $size = ['required', Rule::in(array_keys(config('services.label_printer.sizes')))];

        $data = $request->validate([
            'label_printer_host' => $host,
            'label_size' => $size,
            'shop_printer_host' => $host,
            'shop_label_size' => $size,
            'shop_printer_dpi' => ['required', 'integer', Rule::in([203, 300])],
        ], [
            '*.regex' => 'Enter just the IP address or hostname, e.g. 192.168.4.31 (optionally :port).',
        ]);

        $setting = CompanySetting::current();
        $setting->update($data);

        return response()->json(['message' => 'Label printer settings saved', 'company_setting' => $setting->fresh()]);
    }

    /** Who is emailed when a shipping request is made, and (with the requester) when one is approved. */
    public function updateShipmentNotifications(Request $request)
    {
        $data = $request->validate([
            'user_ids' => 'present|array|max:50',
            'user_ids.*' => 'integer|distinct|exists:users,id',
        ]);

        $setting = CompanySetting::current();
        $setting->update(['shipment_request_notify_user_ids' => array_map('intval', $data['user_ids'])]);

        return response()->json(['message' => 'Shipping notification recipients saved', 'company_setting' => $setting->fresh()]);
    }

    public function uploadLogo(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'logo' => 'required|image|mimes:png,jpg,jpeg,gif,webp|max:4096',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $setting = CompanySetting::current();

        if ($setting->logo_path) {
            Storage::disk('public')->delete($setting->logo_path);
        }

        $path = $request->file('logo')->store('company', 'public');
        $setting->update(['logo_path' => $path]);

        return response()->json([
            'message' => 'Logo updated',
            'company_setting' => $setting->fresh(),
        ]);
    }

    public function deleteLogo()
    {
        $setting = CompanySetting::current();

        if ($setting->logo_path) {
            Storage::disk('public')->delete($setting->logo_path);
            $setting->update(['logo_path' => null]);
        }

        return response()->json(['message' => 'Logo removed', 'company_setting' => $setting->fresh()]);
    }
}
