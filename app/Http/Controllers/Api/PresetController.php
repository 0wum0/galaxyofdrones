<?php

namespace App\Http\Controllers\Api;

use App\Game\PresetManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PresetController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected PresetManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Save a fleet and show all of them in json format.
     *
     * @return array
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:30',
            'quantity' => 'required|array|max:50',
            'quantity.*' => 'nullable|integer|min:0|max:4000000000',
        ]);

        $this->manager->store(
            $request->user(),
            trim(strip_tags($data['name'])) ?: trans('messages.fleet.singular'),
            collect($data['quantity'])->map(fn ($quantity) => (int) $quantity)->filter()
        );

        return $this->manager->all($request->user());
    }

    /**
     * Delete a saved fleet and show the other ones in json format.
     *
     * @return array
     */
    public function destroy(Request $request, $id)
    {
        $this->manager->destroy($request->user(), $id);

        return $this->manager->all($request->user());
    }
}
