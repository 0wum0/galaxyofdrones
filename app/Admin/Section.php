<?php

namespace App\Admin;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of item in the admin panel, for example the buildings.
 */
class Section
{
    /**
     * Constructor.
     *
     * @param array        $columns  label => attribute or closure
     * @param Closure|null $check    returns the errors of the values, field => message
     * @param Closure|null $saved    called after the item is saved
     * @param Closure|null $blocker  returns the reason why the item can not be deleted
     * @param array        $related  title => [section, foreign key]
     */
    public function __construct(
        public string $key,
        public string $group,
        public string $title,
        public string $singular,
        public string $icon,
        public string $model,
        public array $columns,
        public array $fields = [],
        public ?Closure $label = null,
        public array $search = [],
        public array $filters = [],
        public array $with = [],
        public array $sort = ['id', 'desc'],
        public bool $isSmall = false,
        public bool $canCreate = true,
        public bool $canEdit = true,
        public bool $canDelete = true,
        public bool $canFinish = false,
        public ?Closure $check = null,
        public ?Closure $create = null,
        public ?Closure $saved = null,
        public ?Closure $blocker = null,
        public ?Closure $deleted = null,
        public array $related = [],
        public ?string $help = null,
    ) {
    }

    /**
     * Get the table.
     *
     * @return string
     */
    public function table()
    {
        return $this->newModel()->getTable();
    }

    /**
     * Get a new model.
     *
     * @return Model
     */
    public function newModel()
    {
        return new $this->model();
    }

    /**
     * Get the query.
     *
     * @return Builder
     */
    public function query()
    {
        return $this->model::query();
    }

    /**
     * Get the name of the item.
     *
     * @return string
     */
    public function label(Model $model)
    {
        return $this->label
            ? (string) ($this->label)($model)
            : "{$this->singular} {$model->getKey()}";
    }

    /**
     * Search the items.
     */
    public function applySearch(Builder $query, $search)
    {
        if ($search === '') {
            return;
        }

        // The translated names are not in the database.
        if ($this->isSmall) {
            $query->whereKey($this->query()->get()->filter(function ($model) use ($search) {
                return mb_stripos($this->label($model), $search) !== false || $model->getKey() == $search;
            })->modelKeys());

            return;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        $query->where(function (Builder $query) use ($search, $like) {
            if (ctype_digit($search)) {
                $query->orWhere($query->qualifyColumn('id'), $search);
            }

            foreach ($this->search as $column) {
                if (str_contains($column, '.')) {
                    [$relation, $name] = explode('.', $column);

                    $query->orWhereHas($relation, fn ($query) => $query->where($name, 'like', $like));
                } else {
                    $query->orWhere($column, 'like', $like);
                }
            }

            if (! $this->search && ! ctype_digit($search)) {
                $query->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Get all items of a small section.
     *
     * @return array
     */
    public function choices()
    {
        return $this->query()
            ->orderBy($this->sort[0], $this->sort[1])
            ->get()
            ->mapWithKeys(fn ($model) => [$model->getKey() => $this->label($model)])
            ->all();
    }

    /**
     * Get the name by the id.
     *
     * @return string
     */
    public function labelById($id)
    {
        $model = $id ? $this->query()->find($id) : null;

        return $model ? $this->label($model) : '';
    }

    /**
     * Get the field.
     *
     * @return Field|null
     */
    public function field($name)
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }
}
