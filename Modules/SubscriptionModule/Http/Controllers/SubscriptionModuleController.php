<?php

namespace Modules\SubscriptionModule\Http\Controllers;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ServiceManagement\Entities\Service;
use Modules\SubscriptionModule\Entities\SubscriptionService;
use Modules\SubscriptionModule\Entities\BuySubscription;
use Modules\SubscriptionModule\Entities\Pin;
use Modules\SubscriptionModule\Entities\Subscription;
use Illuminate\Support\Facades\DB;


class SubscriptionModuleController extends Controller
{
    /**
     * Display a listing of the resource.
     * @return Renderable
     */
    public function index()
    {
        return view('subscriptionmodule::index');
    }
    public function list()
    {
        $subscriptions = \Modules\SubscriptionModule\Entities\Subscription::all();
        return view('subscriptionmodule::list', compact('subscriptions'));
    }
    /**
     * Show the form for creating a new resource.
     * @return Renderable
     */
    public function create()
    { $services=Service::all();
        return view('subscriptionmodule::create',compact('services'));
    }

    /**
     * Store a newly created resource in storage.
     * @param Request $request
     * @return Renderable
     */
  public function store(Request $request)
{
    // Validate input
    $data = $request->validate([
        'name' => 'required|string|max:255',
        'price' => 'required|numeric',
        'status' => 'required|in:active,inactive',
        'duration' => 'required|numeric',
        'services' => 'required|array|min:1',
        'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
    ]);

    $imageName = null;
$imageurl=null;
    if ($request->hasFile('image')) {
        $imageName = time() . '.' . $request->image->extension();

        // Move to your custom folder
        $imageurl=$request->image->move(public_path('assets/subscriptions'), $imageName);
    }

    // Create subscription
    $subscription = Subscription::create([
        'name' => $data['name'],
        'price' => $data['price'],
        'status' => $data['status'],
        'duration' => $data['duration'],
        'image' => $imageurl, // only filename saved in DB
    ]);

    try {
        foreach ($request->services as $serviceId) {
            SubscriptionService::create([
                'subscription_id' => $subscription->id,
                'service_id' => $serviceId
            ]);
        }
    } catch (\Exception $e) {
        \Log::error('Subscription store error: ' . $e->getMessage());
        return response()->json(['error' => $e->getMessage()], 500);
    }

    return redirect()->route('admin.subscriptionmodule.list')
                     ->with('success', 'Subscription created successfully.');
}


    /**
     * Show the specified resource.
     * @param int $id
     * @return Renderable
     */
    public function show($id)
    {
        return view('subscriptionmodule::show');
    }

    /**
     * Show the form for editing the specified resource.
     * @param int $id
     * @return Renderable
     */
    public function edit($id)
    { try{
        
        $plan =Subscription::findOrFail($id);
        $slectedservices=SubscriptionService::where('subscription_id',$plan->id)->get();
       $services=Service::all();
         return view('subscriptionmodule::edit',compact('plan','services','slectedservices'));
    }
        catch (\Exception $e) {
              dd($e);
    return redirect()->back()->with('error', 'Failed to delete subscription: ' . $e->getMessage());
}
       
    }

    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param int $id
     * @return Renderable
     */
   public function update(Request $request, $id)
{
    $data = $request->validate([
        'name' => 'required|string|max:255',
        'price' => 'required|numeric',
        'status' => 'required|in:active,inactive',
        'duration'=> 'required|numeric',
        'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
    ]);

    $subscription = \Modules\SubscriptionModule\Entities\Subscription::findOrFail($id);

    // Handle new image upload
    if ($request->hasFile('image')) {
        $imageName = time() . '.' . $request->image->extension();
        $request->image->move(public_path('assets/subscriptions'), $imageName);

        // Delete old image if exists
        if ($subscription->image && file_exists(public_path('assets/subscriptions/' . basename($subscription->image)))) {
            unlink(public_path('assets/subscriptions/' . basename($subscription->image)));
        }

        // Save full public path (URL) in DB
        $data['image'] = asset('assets/subscriptions/' . $imageName);
    }

    $subscription->update($data);

    return redirect()->route('admin.subscriptionmodule.list')
                     ->with('success', 'Subscription updated successfully.');
}


    /**
     * Remove the specified resource from storage.
     * @param int $id
     * @return Renderable
     */
    public function delete($id)
    {
        $subscription = \Modules\SubscriptionModule\Entities\Subscription::findOrFail($id);
  $subscription->delete();


        return redirect()->route('admin.subscriptionmodule.list')->with('success', 'Subscription deleted successfully.');
    }
    public function apilist()
{
    $subscriptions = DB::select("
        SELECT 
            subscriptions.id AS subscription_id,
            subscriptions.*,
            services.id AS service_id,
            services.*
        FROM 
            subscriptions
        JOIN 
            subscription_services ON subscriptions.id = subscription_services.subscription_id
        JOIN 
            services ON services.id = subscription_services.service_id
    ");

    return response()->json($subscriptions);
}
public function apiGetMySubcription($id){
    $subscriptions=BuySubscription::where('user_id',$id)->get();
    return response()->json($subscriptions);
}

    public function apistore(Request $request){
        $data = $request->validate([
           'subscription_id' => 'required|exists:subscriptions,id',
           'amount' => 'required|numeric',
           'transaction_id' => 'nullable|string|max:255',
           'payment_method' => 'nullable|string|max:255',
        ]);
        $data['user_id'] = $request->user_id; // Assuming the user is authenticated
        $data['purchase_date'] = now(); // Set the purchase date to now
        $data['status'] = 'active'; // Default status for new purchases
        $subscription = \Modules\SubscriptionModule\Entities\BuySubscription::create($data);
        return response()->json($subscription, 201);
    }
public function generatepin(Request $request, $id)
{
    // Create a hash and take first 6 chars
    $pin = substr(md5($id . time()), 0, 6);

    // Save pin to DB
    Pin::create([
        'pin' => strtoupper($pin),
        'user_id' => $id
    ]);

    return response()->json(['pin' => strtoupper($pin)], 201);
}
public function verifypin(Request $request){
    $pin=Pin::where('pin',$request->pin)->first();
    if($pin){
        $subscription=BuySubscription::where('user_id',$pin->user_id)->first();
        $subscription->total_working=$subscription->total_working+1;
    }
     return response()->json(['pin' => strtoupper($pin)], 201);
}

}
