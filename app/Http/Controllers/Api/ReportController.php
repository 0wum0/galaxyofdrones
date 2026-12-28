<?php

namespace App\Http\Controllers\Api;

use App\Game\ModerationManager;
use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Report a player or a message.
     */
    public function store(Request $request, ModerationManager $manager)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Report::TYPES)],
            'target' => 'required|'.($request->input('type') === 'profile' ? 'string|max:20' : 'integer'),
            'reason' => ['required', Rule::in(Report::REASONS)],
            'text' => 'nullable|string|max:1000',
        ]);

        $manager->report($request->user(), $data['type'], $data['target'], $data['reason'], $data['text'] ?? null);
    }
}
