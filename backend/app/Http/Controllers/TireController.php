<?php
namespace App\Http\Controllers;
use App\Models\Tire;
use App\Models\TireEvent;
use App\Models\Vehicle;
use App\Services\TireService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class TireController extends Controller
{
    public function index(Request $request) {
        $request->validate(['history'=>'nullable|regex:/^[a-f0-9]{24}$/i']);
        $tires=Tire::orderBy('serial')->paginate(20,['*'],'tires_page')->withQueryString();
        $vehicles=Vehicle::where('lifecycle_state','!=',Vehicle::LIFECYCLE_RETIRED)->orderBy('plate_number')->get();
        $eventQuery=TireEvent::query();
        if($request->filled('history')) $eventQuery->where(function($query) use($request) {
            $query->where('tire_id',$request->input('history'))->orWhere('other_tire_id',$request->input('history'));
        });
        $events=$eventQuery->orderByDesc('created_at')->paginate(30,['*'],'events_page')->withQueryString();
        $positions=TireService::POSITIONS;
        return view('tires.index',compact('tires','vehicles','events','positions'));
    }
    public function store(Request $request) {
        $d=$request->validate(['serial'=>['required','string','max:80',Rule::unique(Tire::class,'serial')],
            'brand'=>'required|string|max:80','size'=>'required|string|max:50','purchase_cost'=>'required|numeric|min:0|max:1000000',
            'tread_mm'=>'required|numeric|min:0|max:30', 'minimum_tread_mm'=>'required|numeric|min:0.1|max:10']);
        Tire::create($d+['serial_number'=>$d['serial']]+['status'=>'Stored','replacement_required'=>(float)$d['tread_mm']<=(float)$d['minimum_tread_mm'],'purchase_posted'=>false]);
        return back()->with('success','Tire registered. Purchase cost posts once, on first installation.');
    }
    public function change(Request $request, Tire $tire, TireService $service) {
        $service->change($tire,$request->only('request_id','action','vehicle_id','position','odometer_km','tread_mm','service_cost','notes'),$request->user());
        return back()->with('success','Tire event recorded.');
    }
}
