<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EquityFlag;
use App\Rules\TenantExists;
use App\Services\EquityReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EquityController extends Controller
{
    public function __construct(private readonly EquityReportService $equity) {}

    public function report(Request $request)
    {
        return $this->equity->report(
            $request->filled('term_id') ? $request->integer('term_id') : null,
            $request->input('dimension', 'gender'),
        );
    }

    /**
     * Aggregates only — the spreadsheet a board receives cannot name a child.
     * Every export is written to the audit log.
     */
    public function export(Request $request)
    {
        $data = $request->validate([
            'dimension' => ['nullable', Rule::in(array_keys(EquityReportService::DIMENSIONS))],
            'term_id' => ['nullable', 'integer', new TenantExists('terms')],
        ]);

        $report = $this->equity->report(
            $data['term_id'] ?? null,
            $data['dimension'] ?? 'gender',
        );

        activity('equity')
            ->causedBy($request->user())
            ->withProperties([
                'user_id' => $request->user()?->id,
                'user_name' => $request->user()?->name,
                'exported_at' => now()->toDateTimeString(),
                'dimension' => $report['dimension'],
                'term_id' => $report['term_id'],
                'groups' => count($report['groups']),
                'population' => $report['population']['students'],
            ])
            ->log('equity.report.exported');

        $filename = 'equite-'.$report['dimension'].'-'.today()->toDateString().'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Dimension', 'Groupe', 'Effectif', 'Présence %', 'Réussite %', 'Incidents /100', 'Exclusions /100', 'Remises %']);

            $cell = fn (array $metric) => $metric['value'] === null ? 'Données insuffisantes' : $metric['value'];

            foreach ($report['groups'] as $group) {
                fputcsv($out, [
                    $report['dimension_label'],
                    $group['label'],
                    $group['suppressed'] ? 'Données insuffisantes' : $group['students'],
                    $cell($group['metrics']['attendance']),
                    $cell($group['metrics']['pass_rate']),
                    $cell($group['metrics']['discipline']),
                    $cell($group['metrics']['exclusions']),
                    $cell($group['metrics']['fee_waivers']),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function flags(Request $request)
    {
        return ['items' => $this->equity->flags(
            $request->filled('student_id') ? $request->integer('student_id') : null,
        )];
    }

    public function storeFlag(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'type' => ['required', Rule::in(array_keys(EquityFlag::TYPES))],
            'note' => 'nullable|string|max:2000',
            'confidential' => 'sometimes|boolean',
        ]);

        $flag = $this->equity->recordFlag($data, $request->user());

        return response()->json([
            'id' => $flag->id,
            'student_id' => $flag->student_id,
            'type' => $flag->type,
            'type_label' => EquityFlag::TYPES[$flag->type],
            'confidential' => $flag->confidential,
            'is_active' => $flag->is_active,
        ], 201);
    }

    public function destroyFlag(Request $request, EquityFlag $flag)
    {
        $flag = $this->equity->revokeFlag($flag, $request->user());

        return ['id' => $flag->id, 'is_active' => $flag->is_active];
    }
}
