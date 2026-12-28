<?php

namespace App\Http\Controllers\Api;

use App\Game\DesignManager;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DesignController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected DesignManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the workshop.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Save the modules of a unit.
     *
     * @return array
     */
    public function update(Request $request, Unit $unit)
    {
        $data = $request->validate([
            'modules' => 'present|array|max:'.count(DesignManager::LEVELS),
            'modules.*' => ['nullable', Rule::in(array_keys(DesignManager::MODULES))],
        ]);

        $this->manager->save(auth()->user(), $unit, array_values($data['modules']));

        return $this->index();
    }
}
