<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BackupManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Throwable;

class BackupController extends Controller
{
    const TYPES = [
        BackupManager::AUTO => 'Täglich',
        BackupManager::MANUAL => 'Von Hand',
        BackupManager::BEFORE => 'Vor einer Wiederherstellung',
    ];

    /**
     * Constructor.
     */
    public function __construct(protected BackupManager $manager)
    {
    }

    /**
     * Show the backups.
     */
    public function index()
    {
        return view('admin.backups', [
            'backups' => $this->manager->all(),
            'job' => $this->manager->job(),
            'result' => $this->manager->result(),
        ]);
    }

    /**
     * Make a backup.
     */
    public function store()
    {
        try {
            $name = $this->manager->create();
        } catch (Throwable $e) {
            report($e);

            return back()->with('admin_error', 'Die Sicherung hat nicht geklappt. Der Grund steht unter „Werkzeuge“ im Fehlerprotokoll.');
        }

        return $name
            ? back()->with('admin_success', 'Die Sicherung ist fertig.')
            : back()->with('admin_error', 'Es läuft gerade schon eine Sicherung. Versuche es gleich noch einmal.');
    }

    /**
     * Download a backup.
     */
    public function show($name)
    {
        abort_unless($file = $this->manager->find($name), 404);

        return response()->download($file, $name, ['Content-Type' => 'application/gzip']);
    }

    /**
     * Restore a backup.
     */
    public function restore(Request $request, $name)
    {
        abort_unless($this->manager->find($name), 404);

        if (! Hash::check((string) $request->input('password'), $request->user()->password)) {
            return back()->with('admin_error', 'Das Passwort stimmt nicht. Es wurde nichts verändert.');
        }

        try {
            $this->manager->request($name);
        } catch (Throwable $e) {
            report($e);

            return back()->with('admin_error', 'Diese Sicherung ist beschädigt. Es wurde nichts verändert.');
        }

        return back()->with('admin_success', 'Die Wiederherstellung beginnt innerhalb einer Minute. Das Spiel zeigt so lange eine Wartungsseite.');
    }

    /**
     * Delete a backup.
     */
    public function destroy($name)
    {
        $this->manager->delete($name);

        return back()->with('admin_success', 'Die Sicherung wurde gelöscht.');
    }
}
