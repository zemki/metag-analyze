<?php

namespace App\Http\Controllers;

use App\AllCasesExport;
use App\Cases;
use App\Enums\CaseStatus;
use App\Http\Controllers\Auth\LoginController;
use App\Mail\VerificationEmail;
use App\Mart\MartEntry;
use App\Mart\MartPage;
use App\Mart\MartProject;
use App\Mart\MartQuestion;
use App\Mart\MartSchedule;
use App\Media;
use App\Project;
use App\Role;
use App\User;
use DateTime;
use DB;
use Helper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProjectController extends Controller
{
    protected const string UPDATESTRING = 'update';

    protected const string PROJECT = 'project';

    protected const string REQUIRED = 'required';

    protected const string NULLABLE = 'nullable';

    protected const string INPUTS = 'inputs';

    protected const string MESSAGE = 'message';

    protected const string CASES = 'cases';

    public function index()
    {
        $data['projects'] = $this->projectListFor(auth()->user());

        $data = $this->checkNewsletter($data);

        return view('projects.index', $data);
    }

    /**
     * @return Factory|View
     *
     * @throws AuthorizationException
     */
    public function show(Project $project)
    {
        if (auth()->user()->notOwnerNorInvited($project) && ! auth()->user()->isAdmin()) {
            abort(403);
        }
        $data['breadcrumb'] = [url($project->path()) => strlen($project->name) > 20 ? substr($project->name, 0, 20) . '...' : $project->name];

        // Add isEditable property to the project object
        $project->isEditable = $project->isEditable();
        $data[self::PROJECT] = $project;

        // Optimized query with pagination and eager loading
        $data['casesWithEntries'] = $project->cases()
            ->with([
                'user:id,email',
                'user.profile:user_id,name',
                'entries' => function ($query) {
                    $query->select('id', 'case_id', 'media_id', 'begin', 'end', 'inputs')
                        ->with('media:id,name');
                },
                'files:id,case_id,path',
            ])
            ->select('id', 'name', 'duration', 'user_id', 'created_at', 'project_id')
            ->orderBy('created_at', 'desc')
            ->paginate(50)
            ->through(function ($case) use ($project) {
                // Cache computed values to avoid repeated calculations
                $case->first_day = $case->firstDay();
                $case->start_day = $case->startDay();
                $case->duration_string = Helper::get_string_between($case->duration, 'duration:', '|');
                $case->last_day = $case->lastDay() ?: 'Case not started by the user';
                $case->is_consultable = $case->isConsultable();
                $case->consultable = $case->isConsultable() && ! $case->notYetStarted();
                $case->backend = $case->isBackend();

                // Attach project data for frontend access. The checks above load the
                // real project relation, which would win over this in the JSON.
                $case->unsetRelation('project');
                $case->project = (object) [
                    'id' => $project->id,
                    'is_mart_project' => $project->isMartProject(),
                    'use_entity' => $project->use_entity ?? true,
                    'entity_name' => $project->entity_name ?? 'media',
                ];

                // Optimize entry processing
                $case->entries->each(function ($entry) use ($case) {
                    $entry->media_name = $entry->media ? $entry->media->name : '';

                    if ($entry->inputs) {
                        $inputs = is_string($entry->inputs) ? json_decode($entry->inputs, true) : $entry->inputs;
                        $entry->inputs = $inputs;

                        // Only process file entries if they exist
                        if (isset($inputs['file'])) {
                            $fileObject = $case->files->where('id', $inputs['file'])->first();
                            if ($fileObject) {
                                $entry->file_object = $fileObject;
                                $entry->file_path = $fileObject->path;
                                // Note: File decryption moved to on-demand loading for performance
                            }
                        }

                        if (isset($inputs['firstValue']['media_id'])) {
                            // This should also be optimized with eager loading if frequently used
                            $entry->mediaforFirstValue = Media::where('id', $inputs['firstValue']['media_id'])->value('name') ?: '';
                        }
                    }
                });

                return $case;
            });

        $data[self::CASES] = $project->cases()->select('id', 'name', 'duration', 'user_id', 'created_at')->get();
        $data['casesWithUsers'] = $project->cases()->with(['user:id,email', 'user.profile:user_id,name'])->select('id', 'name', 'user_id')->get();

        // Only include media if project uses entity field or is legacy project
        $useEntity = $project->use_entity ?? true;
        $data[self::PROJECT . 'media'] = $useEntity ? $project->media()->pluck('media.name')->toArray() : [];
        $data['invites'] = $project->membersForDisplay();
        $data['canManageMembers'] = auth()->user()->can('manageMembers', $project);
        $data['inputs'] = config('inputs');
        // Shown next to the project ID; a MeTag project has none.
        $data['projectPassword'] = $project->martProjectPassword();

        return view('projects.show', $data);
    }

    /**
     * Get paginated cases for a project
     */
    public function getCases(Project $project, Request $request)
    {
        if (auth()->user()->notOwnerNorInvited($project) && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('Unauthorized')], 403);
        }

        // Researchers never see a MART participant's email or name: the app
        // account is theirs alone, and the participant ID stands for them.
        $isMart = $project->isMartProject();
        $userRelations = $isMart ? ['user:id'] : ['user:id,email', 'user.profile:user_id,name'];

        $query = $project->cases()
            ->with([
                ...$userRelations,
                'entries' => function ($query) {
                    $query->select('id', 'case_id', 'media_id', 'begin', 'end', 'inputs')
                        ->with('media:id,name');
                },
                'files:id,case_id,path',
            ])
            ->select('id', 'name', 'duration', 'user_id', 'created_at', 'project_id', 'qr_token_uuid', 'qr_token_revoked_at', 'first_login_at');

        // Apply search filter
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search, $isMart) {
                $q->where('name', 'LIKE', "%{$search}%")
                    ->when(! $isMart, fn ($q) => $q->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('email', 'LIKE', "%{$search}%");
                    }));
            });
        }

        // Apply status filter (keep existing SQL for performance, but use enum values)
        // MART cases have no lastDay; the first login starts them (Cases::getStatus).
        $martStatus = $project->isMartProject() ? $request->input('status') : null;
        if ($martStatus === CaseStatus::PENDING->value) {
            $query->whereNull('first_login_at')->where('duration', 'NOT LIKE', '%lastDay:%');
        } elseif ($martStatus === CaseStatus::ACTIVE->value) {
            $query->whereNotNull('first_login_at')->where(function ($q) {
                $q->where('duration', 'NOT LIKE', '%lastDay:%')
                    ->orWhereRaw("STR_TO_DATE(SUBSTRING_INDEX(SUBSTRING_INDEX(duration, 'lastDay:', -1), '|', 1), '%d.%m.%Y') >= CURDATE()");
            });
        } elseif ($request->filled('status')) {
            $status = $request->input('status');
            switch ($status) {
                case CaseStatus::ACTIVE->value:
                    $query->whereRaw("STR_TO_DATE(SUBSTRING_INDEX(SUBSTRING_INDEX(duration, 'lastDay:', -1), '|', 1), '%d.%m.%Y') >= CURDATE()");
                    break;
                case CaseStatus::COMPLETED->value:
                    $query->whereRaw("STR_TO_DATE(SUBSTRING_INDEX(SUBSTRING_INDEX(duration, 'lastDay:', -1), '|', 1), '%d.%m.%Y') < CURDATE()");
                    break;
                case CaseStatus::BACKEND->value:
                    $query->whereRaw("SUBSTRING_INDEX(SUBSTRING_INDEX(duration, 'value:', -1), '|', 1) = '0'");
                    break;
            }
        }

        // Apply sorting
        $sortBy = $request->input('sort_by', 'created_at');
        $sortOrder = $request->input('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        $perPage = $request->input('per_page', 50);
        $cases = $query->paginate($perPage);

        $plannedEnds = [];
        if ($project->isMartProject()) {
            Cases::loadMartEntries($cases->getCollection());
            $plannedEnds = Cases::plannedEnds($project, $cases->getCollection());
        }

        // Process cases with computed properties
        $cases->getCollection()->transform(function ($case) use ($project, $plannedEnds) {
            $case->first_day = $case->firstDay();
            $case->start_day = $case->startDay();
            $case->duration_string = Helper::get_string_between($case->duration, 'duration:', '|');
            $case->last_day = $case->lastDay() ?: 'Case not started by the user';
            $case->status = $case->getStatus()->value;
            $case->is_consultable = $case->isConsultable();
            $case->consultable = $case->isAccessible(); // Use new accessibility logic
            $case->backend = $case->isBackend();
            if ($project->isMartProject()) {
                $case->planned_end = $plannedEnds[$case->id]?->format('Y-m-d H:i');
            }

            // Attach project data for frontend access. The checks above load the
            // real project relation, which would win over this in the JSON.
            $case->unsetRelation('project');
            $case->project = (object) [
                'id' => $project->id,
                'is_mart_project' => $project->isMartProject(),
                'use_entity' => $project->use_entity ?? true,
                'entity_name' => $project->entity_name ?? 'media',
            ];

            // Optimize entry processing
            $case->entries->each(function ($entry) use ($case) {
                $entry->media_name = $entry->media ? $entry->media->name : '';

                if ($entry->inputs) {
                    $inputs = is_string($entry->inputs) ? json_decode($entry->inputs, true) : $entry->inputs;
                    $entry->inputs = $inputs;

                    // Only process file entries if they exist
                    if (isset($inputs['file'])) {
                        $fileObject = $case->files->where('id', $inputs['file'])->first();
                        if ($fileObject && file_exists($fileObject->path)) {
                            // Don't decrypt here - let the frontend fetch via API endpoint
                            // This prevents huge JSON payloads and browser data URI limits
                            $entry->file_object = (object) [
                                'id' => $fileObject->id,
                                'created_at' => $fileObject->created_at ? $fileObject->created_at->format('Y-m-d H:i:s') : null,
                                'size' => $fileObject->size,
                            ];
                            $entry->file_path = $fileObject->path;
                        }
                    }

                    if (isset($inputs['firstValue']['media_id'])) {
                        $entry->mediaforFirstValue = Media::where('id', $inputs['firstValue']['media_id'])->value('name') ?: '';
                    }
                }
            });

            return $case;
        });

        return response()->json($cases);
    }

    /**
     * Show Create form
     *
     * @return View return view with the form to insert a new project
     */
    public function create(Request $request)
    {
        if (auth()->user()->hasReachMaxNumberOfProjecs()) {
            abort(403, __('You reached the max number of projects'));
        }
        $data['breadcrumb'] = ['#' => __('Create a Project')];

        // Get setting and ensure it's boolean
        $martEnabledValue = \App\Setting::get('mart_enabled', true);
        $data['martEnabled'] = filter_var($martEnabledValue, FILTER_VALIDATE_BOOLEAN);
        $data['martPreselected'] = $data['martEnabled'] && $request->hasCookie(LoginController::MART_LOGIN_COOKIE);

        return view('projects.create', $data);
    }

    public function store()
    {
        $media = request()->media;
        $attributes = request()->validate([
            'name' => self::REQUIRED,
            'description' => self::REQUIRED,
            self::INPUTS => self::NULLABLE,
            'entityName' => self::NULLABLE,
            'useEntity' => 'boolean|nullable',
            'isMart' => 'boolean|nullable',
            'startDate' => self::NULLABLE,
            'startTime' => self::NULLABLE,
            'endDate' => self::NULLABLE,
            'endTime' => self::NULLABLE,
            // What participants enter in the app after the project ID.
            'projectPassword' => [\Illuminate\Validation\Rule::requiredIf(request()->boolean('isMart')), 'nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Project::MART_LANGUAGES)],
        ]);

        // Set created_by from authenticated user
        $attributes['created_by'] = auth()->id();

        // Process inputs if provided (MART projects don't have inputs)
        if (isset($attributes[self::INPUTS])) {
            // Check if inputs is already a JSON string or an array
            if (is_string($attributes[self::INPUTS]) && $this->isJson($attributes[self::INPUTS])) {
                $inputs = json_decode($attributes[self::INPUTS], true);
            } else {
                $inputs = $attributes[self::INPUTS];
            }

            // Process each input to ensure answers are properly handled
            foreach ($inputs as &$input) {
                // Check if the input has 'answers' key before attempting to filter
                if (isset($input['answers'])) {
                    $input['answers'] = array_filter($input['answers']);
                } else {
                    // Initialize an empty array for non-choice type inputs
                    $input['answers'] = [];
                }
            }

            $attributes[self::INPUTS] = json_encode($inputs);
        } else {
            // MART projects or projects without inputs - set empty JSON array
            $attributes[self::INPUTS] = json_encode([]);
        }

        // If this is a MART project, add the MART marker to inputs
        if (isset($attributes['isMart']) && $attributes['isMart'] === true) {
            $inputs = json_decode($attributes[self::INPUTS], true);

            $martConfig = [
                'type' => 'mart',
                'name' => 'MART Configuration',
                'answers' => [],
            ];

            // Project Availability Window — both optional. Per spec, an empty
            // start means available right away, an empty end means available
            // indefinitely, so we only include the keys when a date is provided.
            // Stored under projectOptions to match what ProjectOptionsResource
            // reads and what editproject.vue writes back.
            $projectOptions = ['projectPassword' => trim($attributes['projectPassword'])];
            // Without a choice the key is left out and the app picks its own.
            if (! empty($attributes['language'])) {
                $projectOptions['language'] = $attributes['language'];
            }
            if (! empty($attributes['startDate'])) {
                $projectOptions['startDateAndTime'] = [
                    'date' => $attributes['startDate'],
                    'time' => $attributes['startTime'] ?? '00:00',
                ];
            }
            if (! empty($attributes['endDate'])) {
                $projectOptions['endDateAndTime'] = [
                    'date' => $attributes['endDate'],
                    'time' => $attributes['endTime'] ?? '23:59',
                ];
            }
            $martConfig['projectOptions'] = $projectOptions;

            $inputs[] = $martConfig;
            $attributes[self::INPUTS] = json_encode($inputs);
        }

        // Remove MART-specific fields that shouldn't be in the projects table
        unset($attributes['isMart'], $attributes['startDate'], $attributes['startTime'], $attributes['endDate'], $attributes['endTime'], $attributes['projectPassword'], $attributes['language']);

        // Only update entity_name and use_entity for non-legacy projects
        if (request()->has('entityName') || request()->has('useEntity')) {
            // For new projects, apply entity settings
            // Set default entity name if not provided
            $attributes['entity_name'] = $attributes['entityName'] ?? 'entity';
            unset($attributes['entityName']); // Remove the original key

            // Set use_entity flag
            $attributes['use_entity'] = $attributes['useEntity'];
            unset($attributes['useEntity']); // Remove the original key
        }

        $project = auth()->user()->projects()->create($attributes);

        // If this is a MART project, create the corresponding MART database record
        if ($project->isMartProject()) {
            DB::connection('mart')->beginTransaction();
            try {
                MartProject::firstOrCreate([
                    'main_project_id' => $project->id,
                ]);
                DB::connection('mart')->commit();
            } catch (\Exception $e) {
                DB::connection('mart')->rollBack();
                // Also delete the main project to maintain consistency. Quietly:
                // the model's delete hook would hit the same MART failure.
                $project->deleteQuietly();
                throw new \Exception('Failed to create MART project: ' . $e->getMessage());
            }
        }

        // Handle media and entity synchronization
        // Only process media if useEntity is true or if it's a legacy project (no entity_name field)
        $useEntity = $attributes['use_entity'] ?? true; // Default to true for legacy projects
        if ($useEntity !== false && $media && is_array($media)) {
            // Filter out empty values
            $filteredMedia = array_filter($media, function ($value) {
                return ! empty(trim($value));
            });

            // Only sync if we have media items
            if (! empty($filteredMedia)) {
                $this->syncMedia($filteredMedia, $project, $mToSync);
            }
        } elseif ($useEntity === false) {
            // If use_entity is false, clear any existing media
            $project->media()->sync([]);
        }

        // Check if this is an AJAX request (from Vue frontend)
        if (request()->expectsJson() || request()->ajax()) {
            // Return JSON response for AJAX requests (e.g., MART project creation)
            return response()->json([
                'success' => true,
                'id' => $project->id,
                'project' => $project,
                'message' => __('Project created successfully')
            ], 201);
        }

        // return all the users projects
        $data['projects'] = $this->projectListFor(auth()->user());

        $data[self::MESSAGE] = __('project created!');
        $data = $this->checkNewsletter($data);

        return view('projects.index', $data);
    }

    /**
     * A MART config must keep a project password, since participants can't
     * join without one: a blank one is refused, the rest stored trimmed.
     * Inputs without a MART config pass unchanged.
     */
    private function withTrimmedProjectPassword(array $inputs): array
    {
        foreach ($inputs as $index => $input) {
            if (($input['type'] ?? null) !== 'mart') {
                continue;
            }
            $password = trim((string) ($input['projectOptions']['projectPassword'] ?? ''));
            if ($password === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'projectPassword' => __('A MART project needs a project password: participants enter it in the app after the project ID.'),
                ]);
            }
            $inputs[$index]['projectOptions']['projectPassword'] = $password;
        }

        return $inputs;
    }

    /**
     * A MART config's app language is one of Project::MART_LANGUAGES or
     * absent: a blank one is removed, any other value is refused.
     * Inputs without a MART config pass unchanged.
     */
    private function withValidatedMartLanguage(array $inputs): array
    {
        foreach ($inputs as $index => $input) {
            if (($input['type'] ?? null) !== 'mart' || ! is_array($input['projectOptions'] ?? null) || ! array_key_exists('language', $input['projectOptions'])) {
                continue;
            }
            $language = $input['projectOptions']['language'];
            if ($language === null || $language === '') {
                unset($inputs[$index]['projectOptions']['language']);
            } elseif (! is_string($language) || ! in_array($language, Project::MART_LANGUAGES, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'language' => __('App language must be German, English or Spanish.'),
                ]);
            }
        }

        return $inputs;
    }

    protected function syncMedia($media, $project, &$mToSync): void
    {
        if ($media) {
            $mToSync = [];
            foreach (array_filter($media) as $singleMedia) {
                $mediaItem = Media::where(DB::raw('BINARY name'), $singleMedia)->first();
                if (! $mediaItem) {
                    $mediaItem = new Media;
                    $mediaItem->name = $singleMedia;
                    $mediaItem->save();
                }
                array_push($mToSync, $mediaItem->id);
            }
            $project->media()->sync(Media::whereIn('id', $mToSync)->get());
        }
    }

    public function update(Project $project)
    {
        $this->authorize(self::UPDATESTRING, $project);

        // Check if project is editable (MART projects are always editable, non-MART are locked once cases exist)
        if (!$project->isEditable()) {
            return response()->json([
                'success' => false,
                'message' => __('This project cannot be edited because it has existing cases with data. To maintain data integrity, project structure is locked once cases are created.')
            ], 403);
        }

        $media = request()->media;
        $attributes = request()->validate([
            'name' => self::REQUIRED,
            'description' => self::REQUIRED,
            'duration' => self::NULLABLE,
            'is_locked' => 'nullable ',
            self::INPUTS => self::NULLABLE,
            'entityName' => self::NULLABLE,
            'useEntity' => 'boolean|nullable',
        ]);
        // An edit that sends no inputs (e.g. a rename) keeps the stored ones,
        // including the MART config, instead of failing on them.
        if (! isset($attributes[self::INPUTS])) {
            unset($attributes[self::INPUTS]);
        } else {
            // Check if inputs is already a JSON string or an array
            if (is_string($attributes[self::INPUTS]) && $this->isJson($attributes[self::INPUTS])) {
                $decodedAttributes = json_decode($attributes[self::INPUTS], true);
            } else {
                $decodedAttributes = $attributes[self::INPUTS];
            }

            foreach ($decodedAttributes as $input => $value) {
                if (isset($value['answers'])) {
                    $decodedAttributes[$input]['answers'] = array_filter($value['answers'], fn ($v) => ! is_null($v) && $v !== '');
                } else {
                    // Initialize an empty array for non-choice type inputs
                    $decodedAttributes[$input]['answers'] = [];
                }
            }

            $decodedAttributes = $this->withTrimmedProjectPassword($decodedAttributes);
            $decodedAttributes = $this->withValidatedMartLanguage($decodedAttributes);
            // The questionnaire editor owns the data donation break.
            $decodedAttributes = Project::withMartDataDonationBreak($decodedAttributes, $project->martDataDonationBreak());
            $attributes[self::INPUTS] = json_encode($decodedAttributes);
        }

        // Only update entity_name and use_entity for non-legacy projects
        if (request()->has('entityName') || request()->has('useEntity')) {
            $projectDate = new DateTime($project->created_at);
            $cutoffDate = new DateTime(config('app.api_v2_cutoff_date', '2025-03-21'));

            if ($projectDate >= $cutoffDate) {
                // Set default entity name if not provided
                if (request()->has('entityName')) {
                    $attributes['entity_name'] = $attributes['entityName'] ?? 'entity';
                    unset($attributes['entityName']); // Remove the original key
                }

                // Set use_entity flag
                if (request()->has('useEntity')) {
                    $attributes['use_entity'] = $attributes['useEntity'];
                    unset($attributes['useEntity']); // Remove the original key
                }
            } else {
                // For legacy projects, just remove these keys to avoid DB column errors
                if (isset($attributes['entityName'])) {
                    unset($attributes['entityName']);
                }
                if (isset($attributes['useEntity'])) {
                    unset($attributes['useEntity']);
                }
            }
        }

        $project->update($attributes);
        $project->save();

        // If this is a MART project and doesn't have a MartProject record yet, create it
        if ($project->isMartProject() && !$project->martProject()) {
            DB::connection('mart')->beginTransaction();
            try {
                \App\Mart\MartProject::create([
                    'main_project_id' => $project->id,
                ]);
                DB::connection('mart')->commit();
            } catch (\Exception $e) {
                DB::connection('mart')->rollBack();
                \Log::error('Failed to create MART project during update: ' . $e->getMessage());
                // Don't fail the whole update, just log the error
            }
        }

        // Sync MART pages from JSON config to database
        if ($project->isMartProject()) {
            $this->syncMartPages($project);
        }

        // Handle media and entity synchronization
        // Only process media if useEntity is true or it's a legacy project
        $useEntity = $attributes['use_entity'] ?? true; // Default to true for legacy projects
        if ($useEntity !== false && $media && is_array($media)) {
            // Filter out empty values
            $filteredMedia = array_filter($media, function ($value) {
                return ! empty(trim($value));
            });

            // Only sync if we have media items
            if (! empty($filteredMedia)) {
                $this->syncMedia($filteredMedia, $project, $mToSync);
            }
        } elseif ($useEntity === false) {
            // If use_entity is false, clear any existing media
            $project->media()->sync([]);
        }

        return response(__('Updated project successfully'));
    }

    public function duplicate(Project $project)
    {
        $this->authorize('view', $project);

        // Check if original project has MART data
        $originalMartProject = $project->martProject();
        $isMartProject = $originalMartProject !== null;

        // Start main DB transaction
        DB::connection('mysql')->beginTransaction();

        // Only start MART transaction if this is a MART project
        if ($isMartProject) {
            DB::connection('mart')->beginTransaction();
        }

        try {
            $copy = $project->replicate();
            $copy->save();
            $copy->refresh();
            $copy->media()->sync($project->media()->get());

            if ($isMartProject) {
                // Clean up any orphaned MartProject for this ID (can happen if main DB rolled back but MART didn't)
                // This is safe in production because auto-increment IDs don't repeat
                $orphanedMartProject = MartProject::where('main_project_id', $copy->id)->first();
                if ($orphanedMartProject) {
                    // Delete orphaned schedules and their questions
                    $orphanedScheduleIds = MartSchedule::where('mart_project_id', $orphanedMartProject->id)->pluck('id');
                    MartQuestion::whereIn('schedule_id', $orphanedScheduleIds)->delete();
                    MartSchedule::where('mart_project_id', $orphanedMartProject->id)->delete();
                    MartPage::where('mart_project_id', $orphanedMartProject->id)->delete();
                    $orphanedMartProject->delete();
                }

                // Create new MART project for the copy
                $newMartProject = MartProject::create([
                    'main_project_id' => $copy->id,
                ]);

                // Copy all schedules
                $originalSchedules = MartSchedule::forProject($originalMartProject->id)
                    ->with('questions')
                    ->get();

                foreach ($originalSchedules as $originalSchedule) {
                    // Replicate schedule
                    $newSchedule = $originalSchedule->replicate();
                    $newSchedule->mart_project_id = $newMartProject->id;
                    $newSchedule->version = 1; // Its items restart at version 1 too
                    $newSchedule->save();

                    // Copy all questions with NEW UUIDs
                    foreach ($originalSchedule->questions as $originalQuestion) {
                        MartQuestion::create([
                            'schedule_id' => $newSchedule->id,
                            'item_id' => $originalQuestion->item_id,
                            'position' => $originalQuestion->position,
                            'text' => $originalQuestion->text,
                            'type' => $originalQuestion->type,
                            'config' => $originalQuestion->config,
                            'is_mandatory' => $originalQuestion->is_mandatory,
                            'image_url' => $originalQuestion->image_url,
                            'video_url' => $originalQuestion->video_url,
                            'version' => 1, // Reset version for new copy
                            // uuid will be auto-generated by MartQuestion model
                        ]);
                    }
                }

                // Copy all pages
                $originalPages = MartPage::forProject($originalMartProject->id)->get();
                foreach ($originalPages as $originalPage) {
                    $newPage = $originalPage->replicate();
                    $newPage->mart_project_id = $newMartProject->id;
                    $newPage->save();
                }
            }

            // Commit transactions
            DB::connection('mysql')->commit();
            if ($isMartProject) {
                DB::connection('mart')->commit();
            }

            return response(__('Project duplicated'), 200);
        } catch (\Exception $e) {
            // Rollback transactions on error
            DB::connection('mysql')->rollBack();
            if ($isMartProject) {
                DB::connection('mart')->rollBack();
            }

            return response()->json([
                'message' => __('Failed to duplicate project: :error', ['error' => $e->getMessage()]),
            ], 500);
        }
    }

    public function destroy(Project $project, Request $request)
    {
        if ($project->created_by == auth()->user()->id) {
            $project->delete();
            auth()->user()->addAction('delete project', $request->url(), 'user deleted project ' . $project->name);
        } else {
            return response()->json([self::MESSAGE => __('You can\'t delete this project')], 401);
        }
        $projects = $this->projectListFor(auth()->user());

        return response()->json([self::MESSAGE => __('Project Deleted.'), 'projects' => $projects], 200);
    }

    /**
     * @return JsonResponse
     */
    public function inviteUser(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
            self::PROJECT => 'required|integer|exists:projects,id',
        ]);

        $project = Project::findOrFail($request->input(self::PROJECT));
        $this->authorize('manageMembers', $project);

        $email = trim($request->input('email'));
        $owner = $project->created_by();
        if ($owner && strcasecmp($owner->email, $email) === 0) {
            throw ValidationException::withMessages(['email' => __('The project owner already has access.')]);
        }

        // Include soft-deleted users so admin-deleted invitees can be re-invited
        // without colliding with the UNIQUE email index. Restore happens in
        // Auth\VerificationController::newpassword once they prove ownership.
        $user = User::withTrashed()->where('email', '=', $email)->first();

        // Whether this invitation needs a "set your password" mail: either the
        // account is brand new, or it exists but was never verified.
        $needsInvitationMail = false;

        if (! $user) {
            $user = new User;
            $user->email = $email;
            $user->password = Helper::random_str(60);
            $user->password_token = Helper::random_str(60);
            $needsInvitationMail = true;
        } elseif (! $user->hasVerifiedEmail()) {
            $user->password_token = Helper::random_str(60);
            $needsInvitationMail = true;
        }

        // Persist the account, its role and the project invitation together.
        DB::transaction(function () use ($user, $project, $needsInvitationMail) {
            if ($needsInvitationMail) {
                $user->save();
            }

            // Researchers reach the project pages. Other roles the account
            // already has (a MART participant's "user") stay.
            $role = Role::where('name', '=', 'researcher')->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }

            $project->invited()->syncWithoutDetaching($user->id);
        });

        // Sent only after the transaction has committed, so the message can
        // never reference a user that was rolled back.
        if ($needsInvitationMail) {
            try {
                // The text is fixed: request input would end up as HTML in a mail sent from this server.
                Mail::to($user->email)->send(new VerificationEmail($user, config('utilities.emailDefaultText')));
            } catch (Throwable $e) {
                Log::error('Failed to send project invitation email', [
                    'email' => $user->email,
                    'project_id' => $project->id,
                    'error' => $e->getMessage(),
                ]);

                // The invitation itself succeeded, so this is not an error
                // response: the researcher needs to know the mail did not go
                // out, while the user stays in the invited list.
                return response()->json([
                    'user' => Project::memberForDisplay($user),
                    self::MESSAGE => __('The user was invited, but the invitation email could not be sent. Please check the mail configuration and invite again.'),
                    'mail_failed' => true,
                ], 200);
            }
        }

        return response()->json(['user' => Project::memberForDisplay($user), self::MESSAGE => __('user was invited!')], 200);
    }

    public function removeFromProject(Request $request)
    {
        // Without a project, detach() would remove every invitation of that user.
        $request->validate([
            'email' => 'required|email',
            self::PROJECT => 'required|integer|exists:projects,id',
        ]);

        $userWantsToBeRemovedFromStudy = $request->email != auth()->user()->email;
        if ($userWantsToBeRemovedFromStudy) {
            $this->authorize('manageMembers', Project::where('id', $request->input(self::PROJECT))->first());
        }
        $user = User::where('email', '=', $request->email)->first();
        if ($user) {
            $user->invites()->detach($request->input(self::PROJECT));

            return response()->json([self::MESSAGE => __('user was removed from the project!')], 200);
        } else {
            return response()->json([self::MESSAGE => __("The user doesn't exist!")], 403);
        }
    }

    public function export(Project $project)
    {
        if (auth()->user()->notOwnerNorInvited($project)) {
            abort(403, __('you can\'t see the data of this project.'));
        }

        if ($project->isMartProject()) {
            $export = new \App\Exports\Mart\MartProjectExport($project);

            return $export->respond(request('format'));
        }

        $headings = Project::getProjectInputHeadings($project);

        return (new AllCasesExport($project->id, $headings))->download('cases from ' . $project->name . ' project.xlsx');
    }

    /**
     * @return mixed
     */
    private function checkNewsletter($data)
    {
        if (auth()->user()->profile()->exists()) {
            $data['newsletter'] = auth()->user()->profile->newsletter === config('enums.newsletter_status.NOT DECIDED');
        } else {
            $profile = auth()->user()->addProfile(auth()->user());
            $data['newsletter'] = auth()->user()->profile->newsletter === config('enums.newsletter_status.NOT DECIDED');
        }

        return $data;
    }

    /**
     * The home page list: the user's own projects, then those they were
     * invited to, each with the figures its card shows. The number of queries
     * stays the same however many projects or cases there are.
     */
    private function projectListFor(User $user): EloquentCollection
    {
        $owned = $user->projects()->withCount('cases')->get();
        $invited = $user->invites()->withCount('cases')->get();
        $all = $owned->concat($invited);

        $isMart = $all->mapWithKeys(fn (Project $project) => [$project->id => $project->isMartProject()]);
        $entries = $this->entryTotals(
            $isMart->reject(fn ($mart) => $mart)->keys()->all(),
            $isMart->filter()->keys()->all(),
        );
        $members = Project::membersForDisplayByProject($owned->pluck('id')->all());
        $owners = User::whereIn('id', $invited->pluck('created_by')->unique())->pluck('email', 'id');

        $card = function (Project $project, bool $own) use ($isMart, $entries, $members, $owners) {
            $mart = $isMart[$project->id];

            return $project->forceFill([
                'authiscreator' => $own,
                'casescount' => $project->cases_count,
                'entries' => $entries[$project->id] ?? 0,
                // MART projects stay editable (questions are versioned); MeTag ones lock once cases exist.
                'editable' => $own && ($mart || $project->cases_count === 0),
                'entity_name' => $project->entity_name ?? 'media',
                'use_entity' => $project->use_entity ?? true,
                'is_mart_project' => $mart,
                // Only the owner's card lists who it is shared with; an invited card names the owner.
                'members' => $own ? ($members[$project->id] ?? []) : [],
                'owner' => $own ? null : ($owners[$project->created_by] ?? null),
            ]);
        };

        // Keyed by id like merge(), so a project that is both owned and invited appears once.
        return $owned->map(fn (Project $project) => $card($project, true))
            ->merge($invited->map(fn (Project $project) => $card($project, false)));
    }

    /**
     * Entries per project: MeTag entries from the main database, MART
     * submissions from the MART database (whose older empty rows in `entries`
     * are not counted). The MART database is only asked when the list holds a
     * MART project.
     *
     * @return array<int, int> project id => total
     */
    private function entryTotals(array $metagProjectIds, array $martProjectIds): array
    {
        $totals = [];

        if ($metagProjectIds !== []) {
            $totals = DB::table('entries')
                ->join('cases', 'cases.id', '=', 'entries.case_id')
                ->whereIn('cases.project_id', $metagProjectIds)
                ->groupBy('cases.project_id')
                ->selectRaw('cases.project_id, count(*) as total')
                ->pluck('total', 'project_id')
                ->map(fn ($total) => (int) $total)
                ->all();
        }

        if ($martProjectIds !== []) {
            $projectOfCase = Cases::whereIn('project_id', $martProjectIds)->pluck('project_id', 'id');
            if ($projectOfCase->isNotEmpty()) {
                $perCase = MartEntry::whereIn('case_id', $projectOfCase->keys())
                    ->selectRaw('case_id, count(*) as total')
                    ->groupBy('case_id')
                    ->pluck('total', 'case_id');
                foreach ($perCase as $caseId => $total) {
                    $projectId = $projectOfCase[$caseId];
                    $totals[$projectId] = ($totals[$projectId] ?? 0) + (int) $total;
                }
            }
        }

        return $totals;
    }

    /**
     * Check if a string is valid JSON
     *
     * @param  string  $string  The string to check
     * @return bool True if the string is valid JSON, false otherwise
     */
    private function isJson($string)
    {
        json_decode($string);

        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * Sync MART pages from JSON config to the database.
     *
     * @param Project $project The project to sync pages for
     * @return void
     */
    private function syncMartPages(Project $project): void
    {
        $martProject = $project->martProject();
        if (!$martProject) {
            return;
        }

        // Get pages from JSON config
        $inputs = json_decode($project->inputs, true);
        $martConfig = null;
        if (is_array($inputs)) {
            foreach ($inputs as $input) {
                if (isset($input['type']) && $input['type'] === 'mart') {
                    $martConfig = $input;
                    break;
                }
            }
        }

        $pagesFromJson = $martConfig['projectOptions']['pages'] ?? [];

        // Get existing pages from database
        $existingPages = MartPage::forProject($martProject->id)->get()->keyBy('id');

        // Track which pages we've processed
        $processedPageIds = [];

        DB::connection('mart')->beginTransaction();
        try {
            foreach ($pagesFromJson as $index => $pageData) {
                $pageAttributes = [
                    'mart_project_id' => $martProject->id,
                    'name' => $pageData['name'] ?? '',
                    'content' => $pageData['content'] ?? '',
                    'button_text' => $pageData['buttonText'] ?? 'Continue',
                    'show_on_first_app_start' => $pageData['showOnFirstAppStart'] ?? false,
                    'show_in_menu' => $pageData['showInMenu'] ?? false,
                    'page_type' => $pageData['pageType'] ?? null,
                    'sort_order' => $pageData['sortOrder'] ?? $index,
                ];

                // If page has an ID and exists, update it
                if (isset($pageData['id']) && $existingPages->has($pageData['id'])) {
                    $page = $existingPages->get($pageData['id']);
                    $page->update($pageAttributes);
                    $processedPageIds[] = $page->id;
                } else {
                    // Create new page
                    $newPage = MartPage::create($pageAttributes);
                    $processedPageIds[] = $newPage->id;
                }
            }

            // Delete pages that are no longer in the JSON
            $pagesToDelete = $existingPages->keys()->diff($processedPageIds);
            if ($pagesToDelete->isNotEmpty()) {
                MartPage::whereIn('id', $pagesToDelete)->delete();
            }

            DB::connection('mart')->commit();
        } catch (\Exception $e) {
            DB::connection('mart')->rollBack();
            \Log::error('Failed to sync MART pages: ' . $e->getMessage());
        }
    }

    /**
     * Display the treemap visualization for a project
     *
     * @return Factory|View
     *
     * @throws AuthorizationException
     */
    public function treemap(Project $project)
    {
        // Check authorization
        if (auth()->user()->notOwnerNorInvited($project) && ! auth()->user()->isAdmin()) {
            abort(403);
        }

        abort_if($project->isMartProject(), 403, __('The treemap is not available for MART projects.'));

        // Prepare breadcrumb
        $data['breadcrumb'] = [
            url('/projects') => __('Projects'),
            url($project->path()) => strlen($project->name) > 20 ? substr($project->name, 0, 20) . '...' : $project->name,
            url($project->path() . '/treemap') => __('Treemap Visualization'),
        ];

        // Get project data
        $data['project'] = $project;

        // Get all cases with their entries
        $data['cases'] = $project->cases()->with(['entries', 'user'])->get();

        // Get all entries for this project
        $data['entries'] = $project->cases()
            ->join('entries', 'cases.id', '=', 'entries.case_id')
            ->select('entries.*')
            ->get();

        // Get all media/entities used in this project
        $data['media'] = $project->media()->get();

        // Prepare data for JavaScript
        $data['projectJson'] = json_encode($project);
        $data['casesJson'] = json_encode($data['cases']);
        $data['entriesJson'] = json_encode($data['entries']);
        $data['mediaJson'] = json_encode($data['media']);

        return view('projects.treemap', $data);
    }
}
