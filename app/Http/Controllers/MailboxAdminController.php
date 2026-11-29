<?php

namespace App\Http\Controllers;

use App\Models\Mailbox;
use App\Models\User;
use App\Services\Mail\MailboxException;
use App\Services\Mail\MailboxManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Registro y asignación de buzones de correo (spec 011). Solo admin. */
class MailboxAdminController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(Auth::user()->rol === 'admin', 403);

            return $next($request);
        });
    }

    public function index()
    {
        $mailboxes = Mailbox::with('users')->orderBy('email')->get();

        return view('mailboxes.index', compact('mailboxes'));
    }

    public function create()
    {
        return view('mailboxes.form', ['mailbox' => new Mailbox(['active' => true]), 'users' => $this->assignableUsers()]);
    }

    public function store(Request $request)
    {
        $mailbox = new Mailbox();
        $this->save($request, $mailbox);

        return redirect()->route('mailboxes.index')->with('success', "Buzón {$mailbox->email} registrado.");
    }

    public function edit(Mailbox $mailbox)
    {
        return view('mailboxes.form', ['mailbox' => $mailbox->load('users'), 'users' => $this->assignableUsers()]);
    }

    public function update(Request $request, Mailbox $mailbox)
    {
        $this->save($request, $mailbox);

        return redirect()->route('mailboxes.index')->with('success', "Buzón {$mailbox->email} actualizado.");
    }

    public function destroy(Mailbox $mailbox)
    {
        $email = $mailbox->email;
        $mailbox->delete();

        return redirect()->route('mailboxes.index')->with('success', "Buzón {$email} eliminado del sistema (el correo en GoDaddy no se toca).");
    }

    /** Prueba la conexión IMAP del buzón con la contraseña guardada. */
    public function test(Mailbox $mailbox, MailboxManager $manager)
    {
        try {
            $manager->for($mailbox)->test();

            return back()->with('success', "Conexión correcta con {$mailbox->email}.");
        } catch (MailboxException $e) {
            return back()->with('error', "{$mailbox->email}: " . $e->getMessage());
        }
    }

    private function save(Request $request, Mailbox $mailbox): void
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('mailboxes', 'email')->ignore($mailbox->id)],
            'name' => 'nullable|string|max:255',
            // Al editar, vacía = se conserva la contraseña guardada.
            'password' => [$mailbox->exists ? 'nullable' : 'required', 'string', 'max:255'],
            'imap_host' => 'nullable|string|max:255',
            'imap_port' => 'nullable|integer|min:1|max:65535',
            'imap_encryption' => 'nullable|in:ssl,tls,starttls',
            'smtp_host' => 'nullable|string|max:255',
            'smtp_port' => 'nullable|integer|min:1|max:65535',
            'smtp_encryption' => 'nullable|in:ssl,tls',
            'sent_folder' => 'nullable|string|max:255',
            'for_everyone' => 'nullable|boolean',
            'active' => 'nullable|boolean',
            'users' => 'nullable|array',
            'users.*' => ['integer', Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('rol', Mailbox::ROLES))],
        ]);

        $mailbox->fill([
            'email' => strtolower($data['email']),
            'name' => $data['name'] ?? null,
            'imap_host' => $data['imap_host'] ?? null,
            'imap_port' => $data['imap_port'] ?? null,
            'imap_encryption' => $data['imap_encryption'] ?? null,
            'smtp_host' => $data['smtp_host'] ?? null,
            'smtp_port' => $data['smtp_port'] ?? null,
            'smtp_encryption' => $data['smtp_encryption'] ?? null,
            'sent_folder' => $data['sent_folder'] ?? null,
            'for_everyone' => $request->boolean('for_everyone'),
            'active' => $request->boolean('active'),
        ]);
        if (! empty($data['password'])) {
            $mailbox->password = $data['password'];
        }
        $mailbox->save();
        $mailbox->users()->sync($data['users'] ?? []);
    }

    private function assignableUsers()
    {
        return User::whereIn('rol', Mailbox::ROLES)->orderBy('nombre_completo')->get(['id', 'name', 'nombre_completo', 'email', 'rol']);
    }
}
