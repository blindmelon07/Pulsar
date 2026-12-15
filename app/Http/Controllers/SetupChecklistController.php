<?php

namespace App\Http\Controllers;

use App\Services\SetupChecklist;
use Illuminate\Http\RedirectResponse;

/**
 * Hides the dashboard "Get started" list for everyone in the business.
 */
class SetupChecklistController extends Controller
{
    public function __invoke(SetupChecklist $checklist): RedirectResponse
    {
        $checklist->dismiss();

        return redirect()->route('dashboard');
    }
}
