<?php

namespace App\Admin;

use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * One input of a form in the admin panel.
 */
class Field
{
    public $name;
    public $label;
    public $type;
    public $help;
    public $options = [];
    public $section;
    public $columns = [];
    public $rules = [];
    public $default;
    public $isRequired = true;
    public $isReadonly = false;
    public $isReadonlyOnEdit = false;
    public $reader;
    public $writer;

    /**
     * Constructor.
     */
    public function __construct($type, $name, $label)
    {
        $this->type = $type;
        $this->name = $name;
        $this->label = $label;
    }

    public static function text($name, $label, $max = 255)
    {
        return (new static('text', $name, $label))->rules('string', "max:{$max}");
    }

    public static function textarea($name, $label, $max = 10000)
    {
        return (new static('textarea', $name, $label))->rules('string', "max:{$max}");
    }

    public static function password($name, $label)
    {
        return (new static('password', $name, $label))
            ->rules('string', 'min:8', 'max:72')
            ->read(fn () => '')
            ->write(function (Model $model, $value) use ($name) {
                if ($value !== null) {
                    $model->{$name} = Hash::make($value);
                    $model->setRememberToken(null);
                }
            });
    }

    public static function int($name, $label, $min = 0, $max = 4294967295)
    {
        return (new static('int', $name, $label))->rules('integer', "min:{$min}", "max:{$max}")->default($min);
    }

    public static function decimal($name, $label, $min = 0, $max = 1000000)
    {
        return (new static('decimal', $name, $label))->rules('numeric', "min:{$min}", "max:{$max}")->default($min);
    }

    public static function bool($name, $label)
    {
        return (new static('bool', $name, $label))->rules('boolean')->default('0');
    }

    public static function datetime($name, $label)
    {
        return (new static('datetime', $name, $label))->rules('date', 'after:2000-01-01', 'before:2038-01-01');
    }

    public static function select($name, $label, $options)
    {
        return (new static('select', $name, $label))->options($options);
    }

    /**
     * An other item. A small section is a list, a big one is searched.
     */
    public static function relation($name, $label, $section)
    {
        $field = new static('relation', $name, $label);
        $field->section = $section;

        return $field;
    }

    /**
     * A text in German and English.
     */
    public static function translated($name, $label, $isLong = false)
    {
        $field = new static('translated', $name, $label);
        $field->options = ['long' => $isLong];

        return $field;
    }

    /**
     * The quantities of all items of a section.
     */
    public static function quantities($relation, $label, $section, $hasResearch = false)
    {
        $field = new static('quantities', $relation, $label);
        $field->section = $section;
        $field->options = ['research' => $hasResearch];

        return $field->optional();
    }

    public function help($help)
    {
        $this->help = $help;

        return $this;
    }

    public function rules(...$rules)
    {
        $this->rules = array_merge($this->rules, $rules);

        return $this;
    }

    public function options($options)
    {
        $this->options = $options;

        return $this;
    }

    public function default($default)
    {
        $this->default = $default;

        return $this;
    }

    public function optional()
    {
        $this->isRequired = false;

        if ($this->type !== 'bool') {
            $this->default = null;
        }

        return $this;
    }

    public function readonly()
    {
        $this->isReadonly = true;

        return $this;
    }

    public function readonlyOnEdit()
    {
        $this->isReadonlyOnEdit = true;

        return $this;
    }

    public function read(Closure $reader)
    {
        $this->reader = $reader;

        return $this;
    }

    public function write(Closure $writer)
    {
        $this->writer = $writer;

        return $this;
    }

    /**
     * Is it shown only?
     *
     * @return bool
     */
    public function isLocked(Model $model)
    {
        return $this->isReadonly || ($this->isReadonlyOnEdit && $model->exists);
    }

    /**
     * Get the options.
     *
     * @return array
     */
    public function choices()
    {
        return $this->options instanceof Closure
            ? ($this->options)()
            : $this->options;
    }

    /**
     * Get the value for the input. The accessors of the game calculate with the
     * speed and the level, so the value of the database is used.
     *
     * @return mixed
     */
    public function value(Model $model)
    {
        if (! $model->exists && ! $this->isReadonly) {
            return $this->type === 'translated' || $this->type === 'quantities'
                ? []
                : (string) ($this->default instanceof Closure ? ($this->default)() : $this->default);
        }

        if ($this->reader) {
            return $this->normalize(($this->reader)($model));
        }

        if ($this->type === 'quantities') {
            return $model->{$this->name}()->get()->mapWithKeys(function ($item) {
                return [$item->id => [
                    'quantity' => (string) $item->pivot->quantity,
                    'is_researched' => $item->pivot->is_researched ? '1' : '0',
                ]];
            })->all();
        }

        $value = $model->getRawOriginal($this->name);

        if ($this->type === 'translated') {
            return array_map('strval', json_decode((string) $value, true) ?: []);
        }

        return $this->normalize($value);
    }

    /**
     * Get the validation rules.
     *
     * @return array
     */
    public function validation()
    {
        $presence = $this->isRequired ? 'required' : 'nullable';

        if ($this->type === 'translated') {
            $max = $this->options['long'] ? 'max:5000' : 'max:100';

            return [
                "{$this->name}.en" => [$presence, 'string', $max],
                "{$this->name}.de" => ['nullable', 'string', $max],
            ];
        }

        if ($this->type === 'quantities') {
            return [
                $this->name => ['nullable', 'array'],
                "{$this->name}.*.quantity" => ['nullable', 'integer', 'min:0', 'max:4294967295'],
                "{$this->name}.*.is_researched" => ['nullable', 'boolean'],
            ];
        }

        $rules = array_merge([$presence], $this->rules);

        if ($this->type === 'select') {
            $rules[] = 'in:'.implode(',', array_keys($this->choices()));
        } elseif ($this->type === 'relation') {
            $rules[] = 'integer';
            $rules[] = 'exists:'.Sections::get($this->section)->table().',id';
        }

        return [$this->name => $rules];
    }

    /**
     * Fill the model with the validated value.
     */
    public function fill(Model $model, $value)
    {
        if ($this->type === 'datetime' && $value !== null) {
            $value = Carbon::parse($value, config('game.admin_timezone'))->setTimezone('UTC');
        }

        if ($this->writer) {
            ($this->writer)($model, $value);
        } elseif ($this->type === 'translated') {
            $model->{$this->name} = array_filter((array) $value, fn ($text) => $text !== null && $text !== '');
        } else {
            $model->{$this->name} = $value;
        }
    }

    /**
     * Get a value which can be compared with the value of the form.
     *
     * @return string
     */
    protected function normalize($value)
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($this->type === 'datetime') {
            return Carbon::parse($value, 'UTC')
                ->setTimezone(config('game.admin_timezone'))
                ->format('Y-m-d\TH:i:s');
        }

        return (string) $value;
    }
}
