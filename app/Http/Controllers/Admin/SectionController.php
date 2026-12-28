<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Field;
use App\Admin\Section;
use App\Admin\Sections;
use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Game\AccountManager;
use App\Game\CompletionManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Lists, creates, changes and deletes the items of every section.
 */
class SectionController extends Controller
{
    /**
     * List the items.
     */
    public function index(Request $request, $key)
    {
        $section = Sections::get($key);
        $query = $section->query()->with($section->with);
        $search = trim((string) $request->string('q'));

        $section->applySearch($query, $search);

        foreach ($section->filters as $name) {
            $value = $request->query($name);

            if (is_string($value) && $value !== '') {
                $query->where($name, $value);
            }
        }

        [$sort, $direction] = $section->sort;

        $columns = array_filter($section->columns, 'is_string');

        if (in_array($request->query('sort'), $columns, true)) {
            $sort = $request->query('sort');
            $direction = $request->query('richtung') === 'desc' ? 'desc' : 'asc';
        }

        return view('admin.index', [
            'section' => $section,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'items' => $query->orderBy($sort, $direction)->orderBy('id')->paginate(30)->withQueryString(),
        ]);
    }

    /**
     * Search the items for an input.
     */
    public function search(Request $request, $key)
    {
        $section = Sections::get($key);
        $query = $section->query()->with($section->with);

        $section->applySearch($query, trim((string) $request->string('q')));

        // Only the occupied planets can have buildings.
        if ($section->key === 'felder') {
            $query->whereHas('planet', fn ($query) => $query->whereNotNull('user_id'));
        }

        return $query->orderBy('id')->limit(25)->get()->map(fn ($model) => [
            'id' => $model->getKey(),
            'label' => $section->label($model),
        ])->values();
    }

    /**
     * Show the form of a new item.
     */
    public function create(Request $request, $key)
    {
        $section = Sections::get($key);

        abort_unless($section->canCreate, 404);

        $model = $section->newModel();

        return $this->form($section, $model, $request->query());
    }

    /**
     * Show an item.
     */
    public function edit($key, $id)
    {
        $section = Sections::get($key);

        return $this->form($section, $section->query()->findOrFail($id));
    }

    /**
     * Create an item.
     */
    public function store(Request $request, $key)
    {
        $section = Sections::get($key);

        abort_unless($section->canCreate, 404);

        $model = DB::transaction(fn () => $this->save($request, $section, $section->newModel()));

        return redirect()->route($section->canEdit ? 'admin_edit' : 'admin_index', array_filter([
            $section->key, $section->canEdit ? $model->getKey() : null,
        ]))->with('admin_success', "{$section->label($model->refresh())} wurde angelegt.");
    }

    /**
     * Update an item.
     */
    public function update(Request $request, $key, $id)
    {
        $section = Sections::get($key);

        abort_unless($section->canEdit, 404);

        DB::transaction(fn () => $this->save(
            $request, $section, $section->query()->lockForUpdate()->findOrFail($id)
        ));

        return redirect()->route('admin_edit', [$section->key, $id])
            ->with('admin_success', 'Die Änderungen wurden gespeichert.');
    }

    /**
     * Delete an item.
     */
    public function destroy($key, $id)
    {
        $section = Sections::get($key);

        abort_unless($section->canDelete, 404);

        $error = DB::transaction(function () use ($section, $id) {
            $model = $section->query()->lockForUpdate()->findOrFail($id);
            $error = $section->blocker ? ($section->blocker)($model) : null;

            if ($error) {
                return $error;
            }

            $this->notifyPlayers($model);

            // The nested set is changed by the other buildings.
            $model->refresh();

            $model instanceof User && app(AccountManager::class)->canDelete($model)
                ? app(AccountManager::class)->delete($model)
                : $model->delete();

            return null;
        });

        if ($error) {
            return redirect()->route('admin_edit', [$section->key, $id])->with('admin_error', $error);
        }

        if ($section->deleted) {
            ($section->deleted)();
        }

        return redirect()->route('admin_index', $section->key)->with('admin_success', 'Der Eintrag wurde gelöscht.');
    }

    /**
     * Finish a construction, a fleet and so on immediately.
     */
    public function finish(CompletionManager $manager, $key, $id)
    {
        $section = Sections::get($key);

        abort_unless($section->canFinish, 404);

        $manager->finish($section->model, $id);

        return redirect()->route('admin_index', $section->key)->with('admin_success', 'Der Vorgang wurde abgeschlossen.');
    }

    /**
     * Get the form.
     */
    protected function form(Section $section, Model $model, array $defaults = [])
    {
        $values = [];

        foreach ($section->fields as $field) {
            if (! $model->exists && $field->isReadonly) {
                continue;
            }

            $values[$field->name] = isset($defaults[$field->name]) && is_string($defaults[$field->name])
                ? $defaults[$field->name]
                : $field->value($model);
        }

        return view('admin.form', compact('section', 'model', 'values'));
    }

    /**
     * Validate and save the values.
     *
     * @return Model
     */
    protected function save(Request $request, Section $section, Model $model)
    {
        $isNew = ! $model->exists;
        $fields = array_filter($section->fields, fn (Field $field) => ! $field->isLocked($model));

        $rules = [];
        $labels = [];

        foreach ($fields as $field) {
            $rules += $field->validation();
            $labels[$field->name] = $field->label;
            $labels["{$field->name}.en"] = "{$field->label} (Englisch)";
            $labels["{$field->name}.de"] = "{$field->label} (Deutsch)";
            $labels["{$field->name}.*.quantity"] = "{$field->label}: Menge";
        }

        $data = Validator::make($request->all(), $rules, [], $labels)->validate();
        $original = json_decode((string) $request->input('_original'), true) ?: [];
        $values = [];
        $changed = [];

        foreach ($section->fields as $field) {
            $name = $field->name;

            // A value which was not touched is not saved. The game may have
            // changed it while the form was open.
            if (! in_array($field, $fields, true)
                || (! $isNew && array_key_exists($name, $original) && $this->isSame($original[$name], $data[$name] ?? null))) {
                $value = $isNew ? null : $field->value($model);
                $values[$name] = $value === '' ? null : $value;

                continue;
            }

            $values[$name] = $data[$name] ?? null;
            $changed[] = $name;
        }

        if ($section->check && $errors = ($section->check)($model, $values)) {
            throw ValidationException::withMessages($errors);
        }

        $quantities = [];

        foreach ($fields as $field) {
            if ($field->type === 'quantities') {
                $quantities[] = $field;
            } elseif (in_array($field->name, $changed)) {
                $field->fill($model, $values[$field->name]);
            }
        }

        $model->save();

        if ($isNew && $section->create) {
            ($section->create)($model);
        }

        foreach ($quantities as $field) {
            $this->saveQuantities($field, $model, (array) ($data[$field->name] ?? []), (array) ($original[$field->name] ?? []));
        }

        if ($section->saved) {
            ($section->saved)($model, $changed, $values);
        }

        $this->notifyPlayers($model);

        return $model;
    }

    /**
     * Save the changed quantities.
     */
    protected function saveQuantities(Field $field, Model $model, array $data, array $original)
    {
        $relation = $model->{$field->name}();
        $hasResearch = $field->options['research'];
        $ids = array_map('intval', array_keys(Sections::get($field->section)->choices()));
        $existing = $relation->get()->modelKeys();

        foreach ($data as $id => $row) {
            if (! in_array((int) $id, $ids, true)) {
                continue;
            }

            $values = [];
            $quantity = (string) ($row['quantity'] ?? '');

            if ($quantity !== (string) ($original[$id]['quantity'] ?? '')) {
                $values['quantity'] = (int) $quantity;
            }

            if ($hasResearch && (string) ($row['is_researched'] ?? '0') !== (string) ($original[$id]['is_researched'] ?? '0')) {
                $values['is_researched'] = (bool) ($row['is_researched'] ?? false);
            }

            if (! $values) {
                continue;
            }

            if (! $hasResearch && empty($values['quantity'])) {
                $relation->detach($id);
            } elseif (in_array((int) $id, $existing, true)) {
                $relation->updateExistingPivot($id, $values);
            } else {
                $relation->attach($id, $values + ['quantity' => 0] + ($hasResearch ? ['is_researched' => false] : []));
            }
        }
    }

    /**
     * Is it the same value?
     *
     * @return bool
     */
    protected function isSame($original, $value)
    {
        if (is_array($original) || is_array($value)) {
            $clean = fn ($items) => array_filter((array) $items, fn ($item) => $item !== null && $item !== '');

            return $clean($original) == $clean($value);
        }

        return (string) $original === str_replace("\r\n", "\n", (string) $value);
    }

    /**
     * The open pages of the players load the new state.
     */
    protected function notifyPlayers(Model $model)
    {
        $attributes = $model->getAttributes();
        $planetIds = [];
        $userIds = [];

        if ($model instanceof User) {
            $userIds[] = $model->id;
            $planetIds[] = $model->current_id;
        }

        foreach (['planet_id', 'start_id', 'end_id'] as $name) {
            $planetIds[] = $attributes[$name] ?? null;
        }

        foreach (['user_id', 'recipient_id'] as $name) {
            $userIds[] = $attributes[$name] ?? null;
        }

        if (! empty($attributes['grid_id'])) {
            $planetIds[] = $model->grid->planet_id;
        }

        $planetIds = array_filter(array_unique($planetIds));

        foreach ($planetIds as $planetId) {
            event(new PlanetUpdated($planetId));
        }

        $userIds = array_merge($userIds, Planet::whereKey($planetIds)->pluck('user_id')->all());

        foreach (array_filter(array_unique($userIds)) as $userId) {
            event(new UserUpdated($userId));
        }
    }
}
