<?php

namespace App\Http\Controllers\Api;

use App\Game\SkinManager;
use App\Game\AllianceManager;
use App\Game\CouncilManager;
use App\Game\MegastructureManager;
use App\Game\PresenceManager;
use App\Game\WarManager;
use App\Http\Controllers\Controller;
use App\Models\Alliance;
use App\Models\AllianceMessage;
use App\Models\AllianceRequest;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class AllianceController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected AllianceManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the ranking of the alliances in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $search = $request->query('q');

        $alliances = Alliance::query()
            ->when(is_string($search) && trim($search) !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';

                $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('tag', 'like', $like));
            })
            ->withCount('members')
            ->withSum('members', 'experience')
            ->withExists(['requests as is_requested' => fn ($query) => $query->where('user_id', $user->id)->where('is_invitation', false)])
            ->withExists(['requests as is_invited' => fn ($query) => $query->where('user_id', $user->id)->where('is_invitation', true)])
            ->orderByDesc('members_sum_experience')
            ->orderBy('id')
            ->paginate(10);

        return $alliances->through(fn (Alliance $alliance) => [
            'id' => $alliance->id,
            'name' => $alliance->name,
            'tag' => $alliance->tag,
            'logo' => $alliance->logo(),
            'description' => $alliance->description,
            'is_open' => $alliance->is_open,
            'is_full' => $alliance->members_count >= config('game.alliance.member_limit'),
            'is_requested' => (bool) $alliance->is_requested,
            'is_invited' => (bool) $alliance->is_invited,
            'member_count' => $alliance->members_count,
            'experience' => (int) $alliance->members_sum_experience,
        ]);
    }

    /**
     * Show the own alliance in json format.
     *
     * @return array
     */
    public function own()
    {
        $user = auth()->user()->fresh();
        $alliance = $user->alliance;

        return [
            'cost' => config('game.alliance.cost'),
            'limit' => config('game.alliance.member_limit'),
            'role' => $user->alliance_role,
            'unread_count' => $alliance ? $this->unreadCount($user) : 0,
            'invitations' => $alliance ? [] : AllianceRequest::with('alliance')
                ->where('user_id', $user->id)
                ->where('is_invitation', true)
                ->orderBy('id')
                ->get()
                ->map(fn (AllianceRequest $request) => $request->alliance->only(['id', 'name', 'tag', 'description']) + ['logo' => $request->alliance->logo()]),
            'alliance' => $alliance ? [
                'id' => $alliance->id,
                'name' => $alliance->name,
                'tag' => $alliance->tag,
                'logo' => $alliance->logo(),
                'description' => $alliance->description,
                'is_open' => $alliance->is_open,
                'experience' => (int) $alliance->members()->sum('experience'),
                'members' => $alliance->members()
                    ->withCount('planets')
                    ->orderByDesc('alliance_role')
                    ->orderByDesc('experience')
                    ->get()
                    ->map(fn (User $member) => [
                        'username' => $member->username,
                        'avatar' => $member->avatar(),
                        'frame' => SkinManager::chosen($member, SkinManager::FRAME),
                        'level' => $member->level,
                        'is_online' => ! $member->is_bot && app(PresenceManager::class)->isOnline($member),
                        'planet_count' => $member->planets_count,
                        'role' => $member->alliance_role,
                        'is_own' => $member->id == $user->id,
                        'is_bot' => $member->isVisibleBot(),
                        'can_promote' => ! $member->is_bot,
                        'last_login' => $member->is_bot ? null : $member->last_login?->toDateTimeString(),
                    ]),
                'requests' => $user->alliance_role < Alliance::ROLE_OFFICER ? [] : $alliance->requests()
                    ->with('user')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (AllianceRequest $request) => [
                        'id' => $request->id,
                        'username' => $request->user->username,
                        'level' => $request->user->level,
                        'is_invitation' => $request->is_invitation,
                    ]),
            ] : null,
        ];
    }

    /**
     * Found an alliance.
     */
    public function store(Request $request)
    {
        $this->manager->create(auth()->user(), $this->values($request));
    }

    /**
     * Change the own alliance.
     */
    public function update(Request $request)
    {
        $alliance = $this->alliance(Alliance::ROLE_LEADER);

        $alliance->update($this->values($request, $alliance));
    }

    /**
     * Dissolve the own alliance.
     */
    public function destroy()
    {
        $this->alliance(Alliance::ROLE_LEADER)->delete();
    }

    /**
     * Join the alliance or ask for it.
     */
    public function join(Alliance $alliance)
    {
        $this->manager->join(auth()->user(), $alliance);
    }

    /**
     * Take back the own request or decline the invitation.
     */
    public function decline(Alliance $alliance)
    {
        $this->manager->reject(
            $alliance->requests()->where('user_id', auth()->id())->firstOrFail()
        );
    }

    /**
     * Leave the alliance.
     */
    public function leave()
    {
        $this->manager->leave(auth()->user());
    }

    /**
     * Invite a player.
     */
    public function invite(Request $request)
    {
        $alliance = $this->alliance(Alliance::ROLE_OFFICER);

        $data = $request->validate(['username' => 'required|string|max:20']);

        $user = User::where('username', $data['username'])
            ->whereNotNull('started_at')
            ->where('is_enabled', true)
            ->first();

        // A blocked player looks like an unknown player.
        validator(['username' => $user && ! $user->findByBlocked(auth()->user()) ? 1 : null], ['username' => 'required'], [
            'required' => trans('messages.message.no_player'),
        ])->validate();

        $this->manager->invite($alliance, $user);
    }

    /**
     * Accept the request.
     */
    public function accept($id)
    {
        $this->manager->accept(
            $this->alliance(Alliance::ROLE_OFFICER)->requests()->findOrFail($id)
        );
    }

    /**
     * Reject the request or take back the invitation.
     */
    public function reject($id)
    {
        $this->manager->reject(
            $this->alliance(Alliance::ROLE_OFFICER)->requests()->findOrFail($id)
        );
    }

    /**
     * Change the role of a member.
     */
    public function changeRole(Request $request, $username)
    {
        $data = $request->validate(['role' => 'required|integer|between:0,2']);

        $this->manager->changeRole(
            auth()->user(), $this->member($username, Alliance::ROLE_LEADER), (int) $data['role']
        );
    }

    /**
     * Remove a member.
     */
    public function kick($username)
    {
        $member = $this->member($username, Alliance::ROLE_OFFICER);

        if ($member->alliance_role >= auth()->user()->alliance_role) {
            throw new BadRequestHttpException();
        }

        $this->manager->leave($member, 'kicked');
    }

    /**
     * Show the chat in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function messages()
    {
        $user = auth()->user();

        $messages = $this->alliance()->messages()
            ->with('user')
            ->orderByDesc('id')
            ->paginate(30);

        $lastId = (int) $messages->getCollection()->max('id');

        if ($lastId > $user->alliance_read_id) {
            User::whereKey($user->id)->toBase()->update(['alliance_read_id' => $lastId]);
        }

        return $messages->through(fn (AllianceMessage $message) => [
            'id' => $message->id,
            'username' => $message->user?->username,
            'message' => $message->message,
            'event' => $message->event ? trans("messages.alliance.event.{$message->event}", ['username' => $message->message]) : null,
            'is_own' => $message->user_id == $user->id,
            'created_at' => $message->created_at->toDateTimeString(),
        ]);
    }

    /**
     * Write to the chat.
     */
    public function write(Request $request)
    {
        $this->alliance();

        $data = $request->validate(['message' => 'required|string|max:2000']);

        $this->manager->write(auth()->user(), $data['message']);
    }

    /**
     * Show the megastructures.
     *
     * @return array
     */
    public function works(MegastructureManager $manager)
    {
        $this->alliance();

        return $manager->state(auth()->user()->fresh());
    }

    /**
     * Give something for a megastructure.
     *
     * @return array
     */
    public function donate(Request $request, MegastructureManager $manager)
    {
        $this->alliance();

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MegastructureManager::TYPES))],
            'energy' => 'nullable|integer|min:0|max:4000000000',
            'resource_id' => 'nullable|integer|exists:resources,id',
            'quantity' => 'nullable|integer|min:0|max:4000000000',
        ]);

        $manager->donate(
            auth()->user(), $data['type'], (int) ($data['energy'] ?? 0),
            empty($data['resource_id']) ? null : Resource::find($data['resource_id']), (int) ($data['quantity'] ?? 0)
        );

        return $this->works($manager);
    }

    /**
     * Show the galactic council.
     *
     * @return array
     */
    public function council(CouncilManager $manager)
    {
        return $manager->state(auth()->user()->fresh());
    }

    /**
     * Show the war of the own alliance in json format.
     *
     * @return array
     */
    public function war(Request $request, WarManager $manager)
    {
        $this->alliance();

        return $manager->state(auth()->user()->fresh(), $request->query('q'));
    }

    /**
     * Declare war on another alliance.
     *
     * @return array
     */
    public function declareWar(Request $request, WarManager $manager, Alliance $alliance)
    {
        $this->alliance(Alliance::ROLE_OFFICER);
        $manager->declare(auth()->user(), $alliance);

        return $this->war($request, $manager);
    }

    /**
     * Give up the war.
     *
     * @return array
     */
    public function surrender(Request $request, WarManager $manager)
    {
        $this->alliance(Alliance::ROLE_LEADER);
        $manager->surrender(auth()->user());

        return $this->war($request, $manager);
    }

    /**
     * Vote for a law.
     *
     * @return array
     */
    public function vote(Request $request, CouncilManager $manager)
    {
        $this->alliance(Alliance::ROLE_OFFICER);

        $data = $request->validate(['law' => ['required', Rule::in(array_keys(CouncilManager::LAWS))]]);

        $manager->vote(auth()->user(), $data['law']);

        return $this->council($manager);
    }

    /**
     * Get the own alliance if the player has the role.
     *
     * @return Alliance
     */
    protected function alliance($role = Alliance::ROLE_MEMBER)
    {
        $user = auth()->user();

        abort_unless($user->alliance_id && $user->alliance_role >= $role, 403);

        return $user->alliance;
    }

    /**
     * Get the member of the own alliance.
     *
     * @return User
     */
    protected function member($username, $role)
    {
        return $this->alliance($role)->members()->where('username', $username)->firstOrFail();
    }

    /**
     * Get the validated values.
     *
     * @return array
     */
    protected function values(Request $request, ?Alliance $alliance = null)
    {
        $request->merge(['tag' => is_string($request->tag) ? strtoupper($request->tag) : null]);

        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:30', Rule::unique('alliances')->ignore($alliance)],
            'tag' => ['required', 'string', 'min:2', 'max:5', 'regex:/^[A-Z0-9]+$/', Rule::unique('alliances')->ignore($alliance)],
            'description' => 'nullable|string|max:1000',
            'is_open' => 'required|boolean',
        ], [], [
            'name' => trans('messages.alliance.name'),
            'tag' => trans('messages.alliance.tag'),
            'description' => trans('messages.alliance.description'),
        ]);
    }

    /**
     * Get the number of the new chat messages.
     *
     * @return int
     */
    protected function unreadCount(User $user)
    {
        return AllianceMessage::where('alliance_id', $user->alliance_id)
            ->where('id', '>', $user->alliance_read_id)
            ->whereNull('event')
            ->count();
    }
}
