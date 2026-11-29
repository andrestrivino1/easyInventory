<?php

namespace App\Http\Controllers;

use App\Models\RemissionCustomer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** Clientes de las remisiones, con su RUT escaneado en PDF. Solo admin. */
class RemissionCustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(Auth::user()->rol === 'admin', 403);

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q'));
        $customers = RemissionCustomer::withCount('remissions')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('nit', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString();

        return view('remissions.customers.index', compact('customers', 'search'));
    }

    public function create(Request $request)
    {
        return view('remissions.customers.form', [
            'customer' => new RemissionCustomer(),
            'returnTo' => $request->query('volver'),
        ]);
    }

    public function store(Request $request)
    {
        $customer = new RemissionCustomer();
        $this->save($request, $customer);

        if ($request->input('volver') === 'remision') {
            return redirect()->route('remissions.create', ['cliente' => $customer->id])->with('success', 'Cliente creado.');
        }

        return redirect()->route('remission-customers.index')->with('success', 'Cliente creado.');
    }

    public function edit(RemissionCustomer $customer)
    {
        return view('remissions.customers.form', ['customer' => $customer, 'returnTo' => null]);
    }

    public function update(Request $request, RemissionCustomer $customer)
    {
        $this->save($request, $customer);

        return redirect()->route('remission-customers.index')->with('success', 'Cliente actualizado.');
    }

    public function destroy(RemissionCustomer $customer)
    {
        if ($customer->remissions()->exists()) {
            return back()->with('error', 'Este cliente tiene remisiones; no se puede eliminar.');
        }

        if ($customer->rut_path) {
            Storage::delete($customer->rut_path);
        }
        $customer->delete();

        return redirect()->route('remission-customers.index')->with('success', 'Cliente eliminado.');
    }

    /** RUT del cliente (se abre en el navegador). */
    public function rut(RemissionCustomer $customer)
    {
        abort_unless($customer->rut_path && Storage::exists($customer->rut_path), 404);

        return Storage::response($customer->rut_path, $customer->rut_original_name ?: 'RUT-' . $customer->nit . '.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    private function save(Request $request, RemissionCustomer $customer): void
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'nit' => 'required|string|max:40',
            'phone' => 'nullable|string|max:60',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:255',
            'rut' => 'nullable|file|mimes:pdf|max:10240',
            'remove_rut' => 'nullable|boolean',
        ], [
            'rut.mimes' => 'El RUT debe ser un PDF.',
            'rut.max' => 'El RUT no puede pasar de 10 MB.',
        ]);

        $customer->fill(collect($data)->only(['name', 'nit', 'phone', 'address', 'city', 'email'])->all());

        if ($request->hasFile('rut')) {
            if ($customer->rut_path) {
                Storage::delete($customer->rut_path);
            }
            $customer->rut_path = $request->file('rut')->store('remission-customers/rut');
            $customer->rut_original_name = $request->file('rut')->getClientOriginalName();
        } elseif ($request->boolean('remove_rut') && $customer->rut_path) {
            Storage::delete($customer->rut_path);
            $customer->rut_path = null;
            $customer->rut_original_name = null;
        }

        $customer->save();
    }
}
