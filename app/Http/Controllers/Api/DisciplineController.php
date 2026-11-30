<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DisciplineAction;
use App\Models\DisciplineAppeal;
use App\Models\DisciplineCategory;
use App\Models\DisciplineIncident;
use App\Services\DisciplineService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DisciplineController extends Controller
{
    public function __construct(private readonly DisciplineService $discipline) {}

    public function index(Request $request)
    {
        return $this->discipline->register($request)
            ->through(fn (DisciplineIncident $incident) => $this->discipline->payload($incident));
    }

    /** One case, with every step of its timeline. */
    public function show(DisciplineIncident $incident)
    {
        $incident->load([
            'student:id,first_name,last_name,student_number',
            'category',
            'reportedBy:id,first_name,last_name',
            'actions.decidedBy:id,name',
            'actions.secondApprover:id,name',
            'actions.appeals.guardian:id,first_name,last_name',
            'actions.appeals.decidedBy:id,name',
        ]);

        $actions = $incident->actions->map(fn (DisciplineAction $action) => [
            'id' => $action->id,
            'type' => $action->type,
            'starts_on' => $action->starts_on?->toDateString(),
            'ends_on' => $action->ends_on?->toDateString(),
            'notice_sent_at' => $action->notice_sent_at?->toDateTimeString(),
            'response_at' => $action->response_at?->toDateTimeString(),
            'decided_by' => $action->decidedBy?->name,
            'decided_at' => $action->decided_at?->toDateTimeString(),
            'second_approver' => $action->secondApprover?->name,
            'second_approved_at' => $action->second_approved_at?->toDateTimeString(),
            'note' => $action->note,
            'appeals' => $action->appeals->map(fn (DisciplineAppeal $appeal) => [
                'id' => $appeal->id,
                'lodged_at' => $appeal->lodged_at?->toDateString(),
                'guardian' => $appeal->guardian
                    ? trim($appeal->guardian->first_name.' '.$appeal->guardian->last_name)
                    : null,
                'grounds' => $appeal->grounds,
                'outcome' => $appeal->outcome,
                'decided_by' => $appeal->decidedBy?->name,
                'decided_at' => $appeal->decided_at?->toDateTimeString(),
                'open' => $appeal->outcome === null,
            ])->values(),
        ])->values();

        return [
            ...$this->discipline->payload($incident),
            'actions' => $actions,
            'timeline' => $this->timeline($incident, $actions),
        ];
    }

    public function store(Request $request)
    {
        $incident = $this->discipline->createIncident($this->validatedIncident($request, true), $request->user());

        return response()->json($this->discipline->payload($incident->load('student', 'category', 'reportedBy')), 201);
    }

    public function update(Request $request, DisciplineIncident $incident)
    {
        $incident = $this->discipline->updateIncident($incident, $this->validatedIncident($request, false), $request->user());

        return $this->discipline->payload($incident->load('student', 'category', 'reportedBy'));
    }

    public function storeAction(Request $request, DisciplineIncident $incident)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(DisciplineAction::TYPES)],
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'notice_sent_at' => 'nullable|date',
            'response_at' => 'nullable|date|after_or_equal:notice_sent_at',
            'second_approver_id' => 'nullable|integer|exists:users,id',
            'note' => 'nullable|string|max:4000',
        ]);

        $action = $this->discipline->recordAction($incident, $data, $request->user());

        return response()->json([
            'id' => $action->id,
            'type' => $action->type,
            'decided_at' => $action->decided_at?->toDateTimeString(),
            'second_approver_id' => $action->second_approver_id,
        ], 201);
    }

    public function storeAppeal(Request $request, DisciplineAction $action)
    {
        $data = $request->validate([
            'lodged_by_guardian_id' => 'nullable|integer|exists:guardians,id',
            'lodged_at' => 'nullable|date',
            'grounds' => 'required|string|max:4000',
        ]);

        $appeal = $this->discipline->lodgeAppeal($action, $data, $request->user());

        return response()->json([
            'id' => $appeal->id,
            'lodged_at' => $appeal->lodged_at?->toDateString(),
            'grounds' => $appeal->grounds,
            'open' => true,
        ], 201);
    }

    public function closeAppeal(Request $request, DisciplineAppeal $appeal)
    {
        $data = $request->validate([
            'outcome' => 'required|string|max:4000',
        ]);

        $appeal = $this->discipline->closeAppeal($appeal, $data, $request->user());

        return [
            'id' => $appeal->id,
            'outcome' => $appeal->outcome,
            'decided_by' => $appeal->decidedBy?->name,
            'decided_at' => $appeal->decided_at?->toDateTimeString(),
            'open' => false,
        ];
    }

    public function categories()
    {
        return $this->discipline->categories();
    }

    public function storeCategory(Request $request)
    {
        $category = DisciplineCategory::create($this->validatedCategory($request, null));

        activity('discipline')->withProperties(['category_id' => $category->id, 'severity' => $category->severity])
            ->log('discipline_category.created');

        return response()->json($category, 201);
    }

    public function updateCategory(Request $request, DisciplineCategory $category)
    {
        $category->update($this->validatedCategory($request, $category));

        activity('discipline')->withProperties(['category_id' => $category->id])
            ->log('discipline_category.updated');

        return $category;
    }

    public function destroyCategory(DisciplineCategory $category)
    {
        if ($category->incidents()->exists()) {
            throw ValidationException::withMessages([
                'id' => 'This category is used by incidents and cannot be deleted.',
            ]);
        }

        $category->delete();

        return response()->noContent();
    }

    public function approvers()
    {
        return $this->discipline->staffWithAccounts();
    }

    public function watchlist(Request $request)
    {
        return $this->discipline->watchlist(
            $request->filled('term_id') ? $request->integer('term_id') : null,
        );
    }

    public function stats(Request $request)
    {
        return $this->discipline->stats(
            $request->filled('term_id') ? $request->integer('term_id') : null,
        );
    }

    /** The register the school keeps on file, as a spreadsheet. */
    public function export(Request $request)
    {
        $rows = $this->discipline->register($request, 0)->load('actions');
        $filename = 'discipline-'.today()->toDateString().'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Élève', 'Matricule', 'Catégorie', 'Gravité', 'Statut', 'Signalé par', 'Lieu', 'Conséquences', 'Description']);

            foreach ($rows as $incident) {
                $data = $this->discipline->payload($incident);

                fputcsv($out, [
                    $incident->occurred_at?->format('Y-m-d H:i'),
                    $data['student_name'],
                    $data['student_number'],
                    $data['category'],
                    $data['severity'],
                    $data['status'],
                    $data['reported_by'],
                    $data['location'],
                    $incident->actions->pluck('type')->unique()->implode(', '),
                    $data['description'],
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validatedIncident(Request $request, bool $creating): array
    {
        $rules = [
            'student_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:students,id'],
            'discipline_category_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:discipline_categories,id'],
            'reported_by_staff_id' => 'nullable|integer|exists:staff,id',
            'occurred_at' => [$creating ? 'required' : 'sometimes', 'date'],
            'location' => 'nullable|string|max:80',
            'description' => [$creating ? 'required' : 'sometimes', 'string', 'max:4000'],
            'witnesses' => 'nullable|string|max:2000',
            'status' => ['sometimes', Rule::in(DisciplineService::INCIDENT_STATUSES)],
            'term_id' => 'nullable|integer|exists:terms,id',
        ];

        return $request->validate($rules);
    }

    private function validatedCategory(Request $request, ?DisciplineCategory $category): array
    {
        $rules = [
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('discipline_categories', 'name')->ignore($category?->id),
            ],
            'severity' => 'required|integer|min:1|max:4',
            'allowed_consequences' => 'nullable|array',
            'allowed_consequences.*' => [Rule::in(DisciplineAction::TYPES)],
            'description' => 'nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ];

        return $request->validate($rules);
    }

    /** The case as a story: report, each consequence, each appeal. */
    private function timeline(DisciplineIncident $incident, $actions): array
    {
        $entries = [[
            'at' => $incident->occurred_at,
            'kind' => 'incident',
            'title' => 'Incident signalé',
            'detail' => trim(($incident->category?->name ?? '').' · '.$incident->description),
        ]];

        foreach ($actions as $action) {
            $entries[] = [
                'at' => $action['decided_at'] ? Carbon::parse($action['decided_at']) : null,
                'kind' => 'action',
                'title' => 'Conséquence : '.str_replace('_', ' ', (string) $action['type']),
                'detail' => $action['note'],
            ];

            foreach ($action['appeals'] as $appeal) {
                $entries[] = [
                    'at' => $appeal['lodged_at'] ? Carbon::parse($appeal['lodged_at']) : null,
                    'kind' => 'appeal',
                    'title' => 'Appel déposé',
                    'detail' => $appeal['grounds'],
                ];

                if ($appeal['decided_at']) {
                    $entries[] = [
                        'at' => Carbon::parse($appeal['decided_at']),
                        'kind' => 'appeal_decided',
                        'title' => 'Appel tranché',
                        'detail' => $appeal['outcome'],
                    ];
                }
            }
        }

        usort($entries, fn ($a, $b) => ($a['at']?->timestamp ?? 0) <=> ($b['at']?->timestamp ?? 0));

        return array_map(fn ($entry) => [
            ...$entry,
            'at' => $entry['at']?->toDateTimeString(),
        ], $entries);
    }
}
