<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureApiPermission;
use App\Services\Gstr1Exporter;
use Illuminate\Http\Request;

/** Web download of the GSTR-1 CSVs (reports page). */
class GstReportController extends Controller
{
    public function gstr1(Request $request)
    {
        $user = \Auth::user();
        if ($user->type === 'customer' || !EnsureApiPermission::allows($user, ['manage income report'])) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $month = (string) $request->input('month', now()->subMonth()->format('Y-m'));
        $section = (string) $request->input('section', 'b2b');
        if (!Gstr1Exporter::isValidMonth($month) || !in_array($section, Gstr1Exporter::SECTIONS, true)) {
            return redirect()->back()->with('error', __('Choose a month and a GSTR-1 section.'));
        }

        $exporter = new Gstr1Exporter((int) parentId(), $month, ltrim((string) invoicePrefix(), '#'));

        return response($exporter->csv($section), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="gstr1_' . $section . '_' . $month . '.csv"',
        ]);
    }
}
