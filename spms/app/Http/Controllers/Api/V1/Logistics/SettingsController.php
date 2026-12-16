<?php

namespace App\Http\Controllers\Api\V1\Logistics;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The logistics settings page: the person's own emails, and what counts for the whole department. */
class SettingsController extends Controller
{
    public function show(Request $request)
    {
        return response()->json($this->settings($request->user()));
    }

    /** Only changes what is sent. */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'email_new_requests' => 'sometimes|required|boolean',
            'email_cancelled_trips' => 'sometimes|required|boolean',
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:30', $this->isInternationalNumber(...)],
            'late_return_minutes' => 'sometimes|required|integer|min:0|max:1440',
        ]);

        $user = $request->user();

        DB::transaction(function () use ($validated, $user) {
            $user->update(array_intersect_key($validated, array_flip(['email_new_requests', 'email_cancelled_trips'])));

            if (array_key_exists('whatsapp', $validated)) {
                Setting::put(Setting::LOGISTICS_WHATSAPP, $validated['whatsapp'] === null ? null : $this->digits($validated['whatsapp']));
            }
            if (isset($validated['late_return_minutes'])) {
                Setting::put(Setting::LATE_RETURN_MINUTES, $validated['late_return_minutes']);
            }
        });

        return response()->json(['message' => 'Settings saved.', 'settings' => $this->settings($user)]);
    }

    /** For the front page, which people see without signing in. */
    public function contact()
    {
        return response()->json(['whatsapp' => Setting::logisticsWhatsapp()]);
    }

    private function settings(User $user): array
    {
        return [
            'email_new_requests' => $user->email_new_requests,
            'email_cancelled_trips' => $user->email_cancelled_trips,
            'whatsapp' => Setting::logisticsWhatsapp(),
            'late_return_minutes' => Setting::lateReturnMinutes(),
        ];
    }

    /** WhatsApp links only work with the country code, so a local number is refused. */
    private function isInternationalNumber(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^[0-9+()\s.-]+$/', (string) $value) || ! preg_match('/^[1-9]\d{7,14}$/', $this->digits((string) $value))) {
            $fail('Enter the full number, starting with + and the country code.');
        }
    }

    private function digits(string $number): string
    {
        return preg_replace('/^00/', '', preg_replace('/\D/', '', $number));
    }
}
