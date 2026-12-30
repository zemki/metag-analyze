<?php

namespace App;

use App\Mart\MartSchedule;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class Project extends Model
{
    use HasFactory;

    /**
     * Default UI languages a MART project can set for the app. Not
     * config('app.locales'), which holds the web interface's languages.
     */
    public const MART_LANGUAGES = ['de', 'en', 'es'];

    /**
     * @var array
     */
    protected $fillable = [
        'name', 'description', 'duration', 'created_by', 'is_locked', 'inputs',
        'entity_name', 'use_entity', // New entity-related fields
    ];

    /**
     * In-memory cache for MART project to avoid repeated DB queries
     *
     * @var \App\Mart\MartProject|false|null
     */
    protected $martProjectCache = null;

    // this is a recommended way to declare event handlers
    public static function boot()
    {
        parent::boot();
        static::deleting(function ($project) {
            // First, so a MART failure stops the delete before main changes.
            // Cascades remove the related MART rows.
            $project->martProject()?->delete();

            $project->invited()->detach();

            // if the user created the project, delete main DB data
            if ($project->created_by === auth()->user()->id && $project->cases->count() > 0) {
                foreach ($project->cases as $case) {
                    foreach ($case->entries as $entry) {
                        $entry->delete();
                    }
                    $case->delete();
                }
            }
        });
    }

    public static function getProjectInputHeadings(Project $project): array
    {
        $headings = [];
        $inputs = json_decode($project->inputs);

        // Skip MART configuration object if present
        foreach ($inputs as $input) {
            // Skip MART configuration object
            if (property_exists($input, 'type') && $input->type === 'mart') {
                continue;
            }

            // Add each input name only once, regardless of type
            // Multi-choice answers will be comma-separated in a single column
            array_push($headings, $input->name);
        }

        return $headings;
    }

    /**
     * @return mixed
     */
    public function getInputs()
    {
        return json_decode($this->inputs);
    }

    /**
     * @return array
     */
    public function getAnswersInputs()
    {
        $inputs = json_decode($this->inputs);

        $availableAnswers = [];
        $idForInputs = 1;
        foreach ($inputs as $input) {
            // Skip MART configuration object
            if (property_exists($input, 'type') && $input->type === 'mart') {
                continue;
            }
            $tempObj = [];
            if ($input->type === 'scale') {
                $tempArray = [];
                for ($i = 1; $i < 6; $i++) {
                    $tempObj['id'] = $idForInputs;
                    $tempObj['name'] = $i;
                    $tempObj['color'] = config('colors.chartCategories')[$idForInputs];
                    $tempObj['type'] = 'scale';
                    array_push($availableAnswers, (object) $tempObj);
                    $idForInputs++;
                }
                //   array_push($availableAnswers,(object)$tempArray);
            }

            if ($input->type === 'one choice' || $input->type === 'multiple choice') {
                $tempArray = [];
                foreach (array_filter($input->answers) as $key => $answer) {
                    $tempObj['id'] = $idForInputs;
                    $tempObj['name'] = $answer;
                    $tempObj['color'] = config('colors.chartCategories')[$idForInputs];
                    array_push($availableAnswers, (object) $tempObj);
                    $idForInputs++;
                }
            }

            if ($input->type === 'text') {
                $tempObj['id'] = $idForInputs;
                $tempObj['name'] = $input->name;
                $tempObj['type'] = 'text';
                $tempObj['color'] = config('colors.chartCategories')[$idForInputs];
                array_push($availableAnswers, (object) $tempObj);
                $idForInputs++;
            }
        }

        return $availableAnswers;
    }

    /**
     * @return false|mixed|null
     */
    public function getSpecificInput($name)
    {
        if ($this->inputs === '[]') {
            return false;
        }
        $item = null;
        foreach (json_decode($this->inputs) as $input) {
            // Skip MART configuration object
            if (property_exists($input, 'type') && $input->type === 'mart') {
                continue;
            }
            if ($name === $input->name) {
                $item = $input;
                break;
            }
        }

        return $item;
    }

    /**
     * @return array|bool
     */
    public function getProjectInputNames()
    {
        if ($this->inputs === '[]') {
            return false;
        }
        $inputNames = [];
        foreach (json_decode($this->inputs) as $input) {
            // Skip MART configuration object
            if (property_exists($input, 'type') && $input->type === 'mart') {
                continue;
            }
            array_push($inputNames, $input->name);
        }

        return $inputNames;
    }

    /**
     * @return false|null
     */
    public function getNumberOfAnswersByQuestion($question)
    {
        if ($this->inputs === '[]') {
            return false;
        }
        $item = null;
        foreach (json_decode($this->inputs) as $input) {
            // Skip MART configuration object
            if (property_exists($input, 'type') && $input->type === 'mart') {
                continue;
            }
            if ($question === $input->name) {
                $item = property_exists($input, 'numberofanswer') ? $input->numberofanswer : null;
                break;
            }
        }

        return $item;
    }

    /**
     * @return false|null
     */
    public function getAnswersByQuestion($question)
    {
        if ($this->inputs === '[]') {
            return false;
        }
        $item = null;
        $inputs = json_decode($this->inputs);
        foreach ($inputs as $input) {
            // Skip MART configuration object
            if (property_exists($input, 'type') && $input->type === 'mart') {
                continue;
            }
            if ($question === $input->name) {
                $item = property_exists($input, 'answers') ? $input->answers : null;
                break;
            }
        }

        return $item;
    }

    /**
     * Check if the project can be edited.
     * MART projects are always editable (questions support versioning).
     * Non-MART projects are locked once cases exist.
     *
     * @return bool
     */
    public function isEditable()
    {
        // MART projects are always editable (questions support versioning)
        if ($this->isMartProject()) {
            return true;
        }

        // Non-MART projects are locked once cases exist
        return $this->cases()->count() === 0;
    }

    /**
     * @return HasMany
     */
    public function cases()
    {
        return $this->HasMany(Cases::class);
    }

    /**
     * @return HasMany
     */
    public function notBackendcases()
    {
        return $this->HasMany(Cases::class)->where('duration', 'not like', 'value:0%');
    }

    /**
     * @return BelongsToMany
     */
    public function media()
    {
        return $this->belongsToMany(Media::class, 'media_projects');
    }

    /**
     * Get MART pages through the MartProject relationship.
     * This delegates to MartProject's pages() for correct cross-DB query.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function pages()
    {
        $martProject = $this->martProject();
        if ($martProject) {
            return $martProject->pages()->ordered();
        }
        // Return empty query if no MART project
        return MartPage::where('mart_project_id', 0);
    }

    /**
     * Check if this is a MART project
     *
     * @return bool
     */
    public function isMartProject()
    {
        $inputs = json_decode($this->inputs, true);

        if (is_array($inputs)) {
            foreach ($inputs as $input) {
                if (isset($input['type']) && $input['type'] === 'mart') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The password participants enter after the project ID, from the MART
     * config's projectOptions, trimmed; null for a MeTag project or a MART
     * project that has none.
     */
    public function martProjectPassword(): ?string
    {
        $inputs = json_decode($this->inputs, true);
        $martConfig = is_array($inputs) ? collect($inputs)->firstWhere('type', 'mart') : null;
        $password = trim((string) ($martConfig['projectOptions']['projectPassword'] ?? ''));

        return $password === '' ? null : $password;
    }

    /**
     * The project a page is about: the route's {project}, or the project of
     * its {case}; null on pages about neither.
     */
    public static function forRequest(Request $request): ?self
    {
        $project = $request->route('project');
        if (is_numeric($project)) {
            $project = self::find($project);
        }
        if ($project instanceof self) {
            return $project;
        }

        $case = $request->route('case');
        if (is_numeric($case)) {
            $case = Cases::find($case);
        }

        return $case instanceof Cases ? $case->project : null;
    }

    /**
     * The end of the MART project's availability window, from the MART
     * config's projectOptions; null when none is set.
     */
    public function martEndDateTime(): ?Carbon
    {
        $inputs = json_decode($this->inputs, true);
        $martConfig = is_array($inputs) ? collect($inputs)->firstWhere('type', 'mart') : null;

        return MartSchedule::dateTimeFrom($martConfig['projectOptions']['endDateAndTime'] ?? null);
    }

    /**
     * The minimum break between data donation questionnaires in hours, from
     * the MART config's projectOptions; null when none is stored.
     */
    public function martDataDonationBreak(): int|float|null
    {
        $inputs = json_decode($this->inputs, true);
        $martConfig = is_array($inputs) ? collect($inputs)->firstWhere('type', 'mart') : null;
        $hours = $martConfig['projectOptions']['minBreakBetweenDataDonationQuestionnaires'] ?? null;

        return is_numeric($hours) ? $hours + 0 : null;
    }

    /**
     * Gives the MART config in $inputs this break, or none for null. The
     * questionnaire editor sets the break; Project Settings save it through
     * here with the stored value, so they never change it.
     */
    public static function withMartDataDonationBreak(array $inputs, int|float|null $hours): array
    {
        foreach ($inputs as $index => $input) {
            if (($input['type'] ?? null) !== 'mart') {
                continue;
            }
            if ($hours === null) {
                unset($inputs[$index]['projectOptions']['minBreakBetweenDataDonationQuestionnaires']);
            } else {
                $inputs[$index]['projectOptions']['minBreakBetweenDataDonationQuestionnaires'] = $hours;
            }
        }

        return $inputs;
    }

    public function setMartDataDonationBreak(int|float|null $hours): void
    {
        $inputs = json_decode($this->inputs, true) ?: [];
        $this->update(['inputs' => json_encode(self::withMartDataDonationBreak($inputs, $hours))]);
    }

    /**
     * Get the MART project from the MART database (cross-DB query).
     * Returns null if this is not a MART project or no MART data exists, and
     * never queries MART for a MeTag project.
     * Results are cached in-memory to avoid repeated queries during the same request.
     *
     * @return \App\Mart\MartProject|null
     */
    public function martProject()
    {
        if (! $this->isMartProject()) {
            return null;
        }

        // Check if we've already queried this during the request
        if ($this->martProjectCache === null) {
            // Query and cache result (false = not found, to distinguish from null = not checked)
            $this->martProjectCache = \App\Mart\MartProject::where('main_project_id', $this->id)->first() ?: false;
        }

        // Return null if not found (false indicates "checked but not found")
        return $this->martProjectCache === false ? null : $this->martProjectCache;
    }

    /**
     * Check if this project has MART data in the MART database.
     *
     * @return bool
     */
    public function hasMartData()
    {
        return $this->martProject() !== null;
    }

    /**
     * @return string
     */
    public function path()
    {
        return "/projects/{$this->id}";
    }

    /**
     * @return Model|BelongsTo|object|null
     */
    public function created_by()
    {
        return $this->belongsTo(User::class, 'created_by')->first();
    }

    /**
     * @return Cases|Model
     */
    public function addCase($name, $duration)
    {
        return $this->cases()->create(['name' => $name, 'duration' => $duration]);
    }

    /**
     * @return BelongsToMany
     */
    public function invited()
    {
        return $this->belongsToMany(User::class, 'user_projects');
    }

    /**
     * What the sharing screen shows of one invited person: never a token.
     * `pending` means they have not set their password yet.
     */
    public static function memberForDisplay(User $user): array
    {
        return ['id' => $user->id, 'email' => $user->email, 'pending' => ! $user->email_verified_at];
    }

    /** @return array<int, array{id: int, email: string, pending: bool}> */
    public function membersForDisplay(): array
    {
        return self::membersForDisplayByProject([$this->id])[$this->id] ?? [];
    }

    /**
     * Invited people of several projects in one query, keyed by project id.
     *
     * @param  array<int, int>  $projectIds
     * @return array<int, array<int, array{id: int, email: string, pending: bool}>>
     */
    public static function membersForDisplayByProject(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        return User::query()
            ->join('user_projects', 'user_projects.user_id', '=', 'users.id')
            ->whereIn('user_projects.project_id', $projectIds)
            ->orderBy('users.email')
            ->get(['users.id', 'users.email', 'users.email_verified_at', 'user_projects.project_id'])
            ->groupBy('project_id')
            ->map(fn ($users) => $users->map(fn (User $user) => self::memberForDisplay($user))->values()->all())
            ->all();
    }

    /**
     * @return User instance of the creator of the study.
     */
    public function creator()
    {
        return User::find($this->created_by);
    }
}
