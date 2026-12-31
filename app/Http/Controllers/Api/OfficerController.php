<?php

namespace App\Http\Controllers\Api;

use App\Game\OfficerManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class OfficerController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected OfficerManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the officers in json format.
     *
     * @return array
     */
    public function index(Request $request)
    {
        abort_unless(OfficerManager::isEnabled(), 404);

        return $this->manager->state($request->user());
    }

    /**
     * Hire an officer.
     *
     * @return array
     */
    public function store(Request $request, $type)
    {
        $data = $request->validate([
            'days' => 'required|integer', 'price' => 'required|integer', 'expires_at' => 'nullable|string|max:40',
        ]);

        $this->manager->hire($request->user(), $type, (int) $data['days'], $data['price'], $data['expires_at'] ?? null);

        return $this->manager->state($request->user());
    }

    /**
     * Change the share of the resources or the settings.
     *
     * @return array
     */
    public function update(Request $request, $type)
    {
        $data = $request->validate([
            'percent' => 'nullable|integer|between:0,100', 'settings' => 'nullable|array|max:10',
        ]);

        $this->manager->update($request->user(), $type, $data['percent'] ?? null, $data['settings'] ?? null);

        return $this->manager->state($request->user());
    }
}
