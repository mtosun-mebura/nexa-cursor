<?php

namespace App\Modules\NexaTaxi\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\NexaTaxi\Services\TaxiBaggageFitRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BaggageFitRulesController extends Controller
{
    public function edit(TaxiBaggageFitRules $rules): View
    {
        $this->authorizeSuperAdmin();

        return view('taxi::admin.baggage.edit', [
            'types' => $rules->types(),
            'blocks' => $rules->blocks(),
        ]);
    }

    public function update(Request $request, TaxiBaggageFitRules $rules): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $decoded = json_decode((string) $request->input('blocks', '[]'), true);
        if (! is_array($decoded)) {
            return redirect()
                ->route('admin.taxi.baggage.edit')
                ->with('error', __('De bagagecombinaties zijn ongeldig.'));
        }

        $rules->save($decoded);

        return redirect()
            ->route('admin.taxi.baggage.edit')
            ->with('success', __('Bagagecombinaties opgeslagen. Ze gelden voor alle tenants, de website en de app.'));
    }

    private function authorizeSuperAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin') === true, 403);
    }
}
