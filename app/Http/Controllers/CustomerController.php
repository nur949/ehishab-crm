<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Models\Deal;
use App\Support\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class CustomerController extends Controller
{
    private const FILES = ['logo' => 'logo_path', 'card' => 'card_path'];

    public function index(Request $request)
    {
        $user = $request->user();
        $customers = Customer::query()
            ->unless($user->isManager(), fn ($q) => $q->whereHas('deals', fn ($d) => $d->visibleTo($user)))
            ->search($request->query('q'))
            ->when($request->query('district'), fn ($q, $d) => $q->where('district', $d))
            ->withCount(['deals' => fn ($q) => $q->visibleTo($user)])
            ->withSum(['deals as revenue' => fn ($q) => $q->visibleTo($user)], 'total')
            ->withMax(['deals as last_sale' => fn ($q) => $q->visibleTo($user)], 'sale_date')
            ->orderByDesc('last_sale')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('customers.index', compact('customers'));
    }

    /**
     * Sale form helper: is this phone already a client? Staff who cannot see
     * the client only learn that it exists, not who it is.
     */
    public function lookup(Request $request)
    {
        $phone = Customer::normalizePhone($request->query('phone'));
        $customer = $phone && strlen($phone) >= 11
            ? Customer::where('phone', $phone)->orWhere('alt_phone', 'like', "%{$phone}%")->withCount('deals')->first()
            : null;

        if (! $customer) {
            return response()->json(['found' => false]);
        }
        if ($request->user()->cannot('view', $customer)) {
            return response()->json(['found' => true, 'visible' => false]);
        }

        return response()->json([
            'found' => true,
            'visible' => true,
            'name' => $customer->display_name,
            'deals' => $customer->deals_count,
            'url' => route('customers.show', $customer),
            'fields' => $customer->only(['owner_name', 'business_name', 'alt_phone', 'email', 'address', 'district', 'business_type']),
        ]);
    }

    public function show(Request $request, Customer $customer)
    {
        Gate::authorize('view', $customer);

        return view('customers.show', [
            'customer' => $customer,
            'deals' => Deal::where('customer_id', $customer->id)->visibleTo($request->user())
                ->with(['seller:id,name', 'engineer:id,name', 'items:id,deal_id,name,quantity'])
                ->orderByDesc('sale_date')->get(),
        ]);
    }

    public function edit(Customer $customer)
    {
        Gate::authorize('update', $customer);

        return view('customers.form', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer)
    {
        $data = $request->safe()->except(['logo', 'card']);
        $data['phone'] = Customer::normalizePhone($data['phone']);
        foreach (['nid_received', 'logo_received', 'card_received'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        // A blank NID field keeps the stored number; the form never echoes it back.
        if (blank($data['nid_number'] ?? null)) {
            unset($data['nid_number']);
        }
        $customer->fill($data);

        foreach (self::FILES as $input => $column) {
            if ($request->hasFile($input)) {
                PrivateFiles::delete($customer->{$column});
                $customer->{$column} = PrivateFiles::store($request->file($input), 'customers/'.$customer->id)['path'];
            } elseif ($request->boolean('remove_'.$input)) {
                PrivateFiles::delete($customer->{$column});
                $customer->{$column} = null;
            }
        }
        $customer->save();

        return $this->done('Client saved.', route('customers.show', $customer));
    }

    public function file(Customer $customer, string $kind)
    {
        Gate::authorize('view', $customer);
        $path = $customer->{self::FILES[$kind] ?? abort(404)};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $kind.'-'.$customer->id.'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
