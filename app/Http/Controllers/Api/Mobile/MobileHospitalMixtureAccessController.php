<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\HospitalMobileCatalog;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class MobileHospitalMixtureAccessController extends Controller
{
    private const LIFETIME_SECONDS = 120;

    private const CATEGORIES = [
        'oncologicos' => 'Oncológicos',
        'antibioticos' => 'Antibióticos',
        'nutricionales' => 'Nutricionales',
    ];

    public function options(Request $request, HospitalMobileCatalog $catalog): JsonResponse
    {
        $user = $this->hospitalUser($request->user());
        $categories = $this->categories($user, $catalog);

        return response()->json([
            'hospital' => ['id' => (int) $user->hospital_id, 'name' => $user->hospital->name],
            'categories' => $categories,
            'message' => $categories === []
                ? 'Tu hospital no tiene categorías disponibles para solicitar mezclas. Solicita al administrador que revise tus permisos, la central y las listas asignadas.'
                : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function access(Request $request, HospitalMobileCatalog $catalog): JsonResponse
    {
        $data = $request->validate([
            'category' => 'required|in:oncologicos,antibioticos,nutricionales',
            'hospital_id' => 'prohibited',
            'user_id' => 'prohibited',
        ]);
        $user = $this->hospitalUser($request->user());
        abort_unless($this->allowsCategory($user, $data['category'], $catalog), 403,
            'No tienes acceso para crear esta solicitud de mezcla.');
        $this->requireSecureOrLocalOrigin($request);

        $token = Str::random(64);
        $expires = now()->addSeconds(self::LIFETIME_SECONDS);
        Cache::put($this->cacheKey($token), [
            'user_id' => $user->id,
            'hospital_id' => $user->hospital_id,
            'category' => $data['category'],
            'expires_at' => $expires->getTimestamp(),
        ], $expires);

        // Relative signatures remain valid on localhost and the emulator's 10.0.2.2 host.
        $relativeUrl = URL::temporarySignedRoute('mobile.hospital.mixture-request.open', $expires,
            ['token' => $token], absolute: false);

        return response()->json([
            'url' => $request->getSchemeAndHttpHost().$relativeUrl,
            'expires_at' => $expires->toIso8601String(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function open(Request $request, string $token, HospitalMobileCatalog $catalog): RedirectResponse
    {
        $this->requireSecureOrLocalOrigin($request);
        $key = $this->cacheKey($token);

        try {
            return Cache::lock($key.':lock', 5)->block(2, function () use ($key, $request, $catalog) {
                $access = Cache::pull($key);
                abort_unless(is_array($access) && (int) ($access['expires_at'] ?? 0) > now()->getTimestamp(),
                    403, 'Este acceso venció o ya fue utilizado. Abre nuevamente la solicitud desde la app.');
                $user = $this->hospitalUser(User::find($access['user_id'] ?? null));
                abort_unless((int) $user->hospital_id === (int) $access['hospital_id']
                    && $this->allowsCategory($user, $access['category'], $catalog), 403,
                    'El acceso del hospital cambió. Abre nuevamente la solicitud desde la app.');

                // The existing web forms keep all their own clinical validation and authorization.
                $request->session()->invalidate();
                Auth::guard('web')->login($user);
                $request->session()->regenerate();
                $request->session()->regenerateToken();

                $route = $access['category'] === 'nutricionales'
                    ? 'admin.nutricionales.solicitudes.create'
                    : 'admin.oncologicos.solicitudes.create';
                // Reuse the full clinical form in its existing embedded presentation.
                // Its hidden request_popup input and saved redirect preserve this mode.
                $parameters = ['request_popup' => 1];
                if ($access['category'] === 'antibioticos') $parameters['tipo_solicitud'] = 'antibioticos';

                return (new RedirectResponse(route($route, $parameters, false), 303))
                    ->header('Cache-Control', 'no-store, private')
                    ->header('Referrer-Policy', 'no-referrer');
            });
        } catch (LockTimeoutException) {
            abort(409, 'Este acceso se está abriendo. Intenta nuevamente desde la app.');
        }
    }

    private function hospitalUser(?User $user): User
    {
        // Recheck current grants/settings rather than previously loaded token-user relations.
        $user = $user ? User::find($user->getKey()) : null;
        abort_unless($user?->is_active && $user->hospital_id && $user->hasAnyRole(['Cliente', 'Institucion'])
            && ! $user->isBlockedByOrganization(), 403, 'Acceso hospitalario requerido.');
        $user->loadMissing('hospital');
        abort_unless($user->hospital?->is_active && $user->hospital->access_is_active,
            403, 'Acceso hospitalario requerido.');

        return $user;
    }

    private function categories(User $user, HospitalMobileCatalog $catalog): array
    {
        $categories = [];
        foreach (self::CATEGORIES as $category => $label) {
            if ($this->allowsCategory($user, $category, $catalog)) {
                $categories[] = ['category' => $category, 'label' => $label];
            }
        }

        return $categories;
    }

    private function allowsCategory(User $user, string $category, HospitalMobileCatalog $catalog): bool
    {
        if (! isset(self::CATEGORIES[$category]) || ! $user->hospital->laboratory_id) {
            return false;
        }
        $permission = $category === 'nutricionales' ? 'nutricionales' : 'oncologicos';
        if (! $user->can($permission.'_solicitudes_create') || ! $user->can($permission.'_solicitudes_store')) {
            return false;
        }
        $service = match ($category) {
            'oncologicos' => 'oncology', 'antibioticos' => 'antibiotics', default => 'nutrition',
        };
        if ($user->hospital->service_lines_configured && ! $user->hospital->offersService($service)) {
            return false;
        }

        return $catalog->products($user->hospital, $category) !== [];
    }

    private function cacheKey(string $token): string
    {
        return 'mobile:mixture-request-access:'.hash('sha256', $token);
    }

    private function requireSecureOrLocalOrigin(Request $request): void
    {
        abort_unless($request->isSecure() || in_array(strtolower($request->getHost()),
            ['localhost', '127.0.0.1', '::1', '[::1]', '10.0.2.2'], true),
            503, 'El acceso al formulario requiere HTTPS.');
    }
}
