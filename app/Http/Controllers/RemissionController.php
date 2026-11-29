<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Remission;
use App\Models\RemissionCustomer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Remisiones con consecutivo VDS-n (pedido de Pablo, 29-nov). Se hacen con los
 * productos creados, sin mirar stock. Fecha = el día en que se elabora; vendedor =
 * quien la elabora. Por ahora solo el admin.
 */
class RemissionController extends Controller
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
        $number = (int) preg_replace('/\D/', '', $search);

        $remissions = Remission::query()
            ->when($search !== '', function ($q) use ($search, $number) {
                $q->where(function ($w) use ($search, $number) {
                    $w->where('customer_name', 'like', "%{$search}%")->orWhere('customer_nit', 'like', "%{$search}%");
                    if ($number > 0) {
                        $w->orWhere('number', $number);
                    }
                });
            })
            ->orderByDesc('number')
            ->paginate(30)
            ->withQueryString();

        return view('remissions.index', compact('remissions', 'search'));
    }

    public function create(Request $request)
    {
        return view('remissions.create', [
            'customers' => RemissionCustomer::orderBy('name')->get(),
            'products' => $this->products(),
            'selectedCustomer' => (int) $request->query('cliente'),
            'nextCode' => Remission::PREFIX . (((int) Remission::max('number')) + 1),
            'sellerName' => self::sellerName(Auth::user()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'remission_customer_id' => 'required|exists:remission_customers,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0|max:9999999',
            'items.*.unit_price' => 'required|numeric|min:0|max:999999999999',
            'notes' => 'nullable|string|max:1000',
        ], [
            'remission_customer_id.required' => 'Elija el cliente.',
            'items.required' => 'Agregue al menos un producto.',
            'items.*.quantity.gt' => 'La cantidad debe ser mayor que cero.',
        ]);

        $customer = RemissionCustomer::findOrFail($data['remission_customer_id']);
        $products = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
        $user = Auth::user();

        $remission = DB::transaction(function () use ($data, $customer, $products, $user) {
            $remission = Remission::create([
                'number' => Remission::nextNumber(),
                'remission_customer_id' => $customer->id,
                'issued_on' => now()->toDateString(),
                'seller_user_id' => $user->id,
                'seller_name' => self::sellerName($user),
                'customer_name' => $customer->name,
                'customer_nit' => $customer->nit,
                'customer_phone' => $customer->phone,
                'customer_address' => $customer->address,
                'customer_city' => $customer->city,
                'notes' => $data['notes'] ?? null,
            ]);

            $total = 0;
            foreach (array_values($data['items']) as $i => $item) {
                $product = $products[$item['product_id']];
                $quantity = round((float) $item['quantity'], 2);
                $price = round((float) $item['unit_price'], 2);
                $lineTotal = round($quantity * $price, 2);
                $total += $lineTotal;

                $remission->items()->create([
                    'position' => $i + 1,
                    'product_id' => $product->id,
                    'product_code' => (string) $product->codigo,
                    'description' => self::describe($product),
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'total' => $lineTotal,
                ]);
            }

            $remission->update(['total' => round($total, 2)]);

            return $remission;
        });

        return redirect()->route('remissions.index')
            ->with('success', "Remisión {$remission->code} creada.")
            ->with('open_remission', route('remissions.show', $remission));
    }

    /** PDF en el navegador. */
    public function show(Remission $remission)
    {
        return $this->pdf($remission)->stream($this->filename($remission));
    }

    public function download(Remission $remission)
    {
        return $this->pdf($remission)->download($this->filename($remission));
    }

    /** Anular: el número queda usado y el PDF sale marcado ANULADA. */
    public function annul(Remission $remission)
    {
        if (! $remission->isAnnulled()) {
            $remission->update(['annulled_at' => now(), 'annulled_by_user_id' => Auth::id()]);
        }

        return back()->with('success', "Remisión {$remission->code} anulada.");
    }

    /** Nombre del vendedor: el nombre completo del usuario que elabora la remisión. */
    public static function sellerName($user): string
    {
        $name = trim((string) ($user->nombre_completo ?: $user->name));

        return mb_convert_case(mb_strtolower($name), MB_CASE_TITLE, 'UTF-8');
    }

    /** Descripción del producto: nombre y medidas (si el nombre no las trae ya). */
    public static function describe(Product $product): string
    {
        $name = trim((string) $product->nombre);
        $sizes = trim((string) $product->medidas);

        if ($sizes !== '' && stripos(str_replace(' ', '', $name), str_replace(' ', '', $sizes)) === false) {
            $name .= ' ' . $sizes;
        }

        return mb_substr($name, 0, 255);
    }

    private function products()
    {
        return Product::whereNull('almacen_id')->orderBy('nombre')->get(['id', 'codigo', 'nombre', 'medidas']);
    }

    private function pdf(Remission $remission)
    {
        $remission->load('items');
        $logo = is_file(public_path('logo-pdf.jpg')) ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents(public_path('logo-pdf.jpg'))) : null;

        return Pdf::loadView('remissions.pdf', [
            'remission' => $remission,
            'company' => config('remission.company'),
            'observations' => config('remission.observations'),
            'logo' => $logo,
        ])->setPaper('letter', 'portrait');
    }

    private function filename(Remission $remission): string
    {
        $customer = preg_replace('/[^A-Za-z0-9 ]+/', '', $remission->customer_name);

        return trim("RM {$remission->code} {$customer}") . '.pdf';
    }
}
