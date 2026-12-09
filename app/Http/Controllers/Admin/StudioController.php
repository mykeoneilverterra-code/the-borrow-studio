<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffRequest;
use Illuminate\Support\Facades\Gate;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use App\Services\BorrowStudioAudit;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudioController extends Controller
{
    private function manager(Request $request): void
    {
        abort_unless(in_array($request->user()->borrow_role, ['owner','manager'], true), 403);
    }
    private function owner(Request $request): void
    {
        abort_unless($request->user()->borrow_role === 'owner', 403);
    }
    private function log(Request $request, string $action, ?Rental $rental = null,
        ?string $before = null, ?string $after = null, ?string $ref = null, ?string $note = null): void
    {
        BorrowStudioAudit::write($request->user()->id, $action, $rental?->id,
            $rental?->reference, $before, $after, $ref, $note);
    }
    private function sync(GoogleSheetsBookingSync $sheets, Rental $rental, string $message): \Illuminate\Http\RedirectResponse
    {
        $ok = $sheets->sync($rental->refresh()->load('dress'));
        DB::table('borrow_sync_attempts')->insert([
            'rental_id'=>$rental->id,'succeeded'=>$ok,'initiator'=>'admin',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with($ok ? 'success' : 'warning', $message . ($ok
            ? ' Google Sheets updated.' : ' Saved to MySQL; Google Sheets sync needs retry.'));
    }
    public function calendar(Request $request)
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'dress_id' => ['nullable', 'integer', 'exists:dresses,id'],
        ]);
        $month = $data['month'] ?? now('Asia/Manila')->format('Y-m');
        $first = Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Asia/Manila');
        $last = $first->copy()->endOfMonth();
        $query = Rental::with('dress')
            ->whereDate('start_date', '<=', $last->toDateString())
            ->whereDate('return_date', '>=', $first->toDateString())
            ->whereIn('status', Rental::BLOCKING_STATUSES);
        if (!empty($data['dress_id'])) $query->where('dress_id', $data['dress_id']);

        // MySQL remains the source of truth. Do NOT hide checkout-expired rows
        // by timestamp alone: Laravel's checkout blocker still holds them until
        // the PayMongo expiry command verifies that the provider session closed.
        $matchingCount = (clone $query)->count();
        $bookings = $query->orderBy('start_date')->orderBy('id')->limit(1000)->get();
        $bookingCount = $bookings->count();
        $holdCount = $bookings->filter(fn ($r) => in_array($r->status,
            ['pending','pending_payment','payment_review'], true))->count();
        $dateNow = now();
        $labelFor = function (Rental $r) use ($dateNow) {
            if ($r->status === 'pending_payment' && $r->payment_expires_at &&
                $r->payment_expires_at->lte($dateNow)) {
                return ['label' => 'Checkout expiry — verify', 'class' => 'needs-review'];
            }
            if ($r->status === 'pending_payment') return ['label' => 'Checkout hold', 'class' => 'checkout'];
            if ($r->status === 'payment_review') return ['label' => 'Payment review', 'class' => 'needs-review'];
            if ($r->status === 'pending') return ['label' => 'Reservation request · awaiting payment', 'class' => 'needs-review'];
            if (in_array($r->status, ['reserved','confirmed'], true)) {
                return $r->payment_status === 'paid' && $r->rental_paid_at
                    ? ['label' => ucfirst($r->status).' · paid', 'class' => 'reserved']
                    : ['label' => ucfirst($r->status).' · payment unverified', 'class' => 'needs-review'];
            }
            return ['label' => ucwords(str_replace('_', ' ', $r->status)), 'class' => 'out'];
        };
        $days = [];
        for ($date = $first->copy(); $date->lte($last); $date->addDay()) {
            $day = $date->toDateString();
            $events = $bookings->filter(fn ($r) =>
                $r->start_date->toDateString() <= $day &&
                $r->return_date->toDateString() >= $day)->values();
            $days[] = ['date' => $day, 'events' => $events];
        }
        $dresses = Dress::orderBy('name')->get(['id','name','size','color']);
        $selectedDress = $data['dress_id'] ?? null;
        return view('admin.studio.calendar', compact('month','first','last','days',
            'dresses','selectedDress','bookings','bookingCount','matchingCount','holdCount','labelFor'));
    }
    public function payments(Request $request)
    {
        $filter=$request->validate(['view'=>['nullable',Rule::in(['paid','unpaid','deposit_due','all'])]]);
        $view=$filter['view'] ?? 'all';
        $query=Rental::with('dress')->latest();
        if($view==='paid') $query->where('payment_status','paid')->whereNotNull('rental_paid_at');
        if($view==='unpaid') $query->where(function($q){$q->where('payment_status','!=','paid')->orWhereNull('payment_status');});
        if($view==='deposit_due') $query->whereIn('status',['reserved','confirmed'])
            ->where('payment_status','paid')->whereNotNull('rental_paid_at')
            ->where('deposit_status','not_collected');
        $rentals=$query->paginate(20)->withQueryString();
        return view('admin.studio.payments',compact('rentals','view'));
    }
    public function deliveries()
    {
        $rentals=Rental::with(['dress', 'dressUnit'])->whereIn('status',
            ['reserved','confirmed','picked_up','ongoing','late','returned'])
            ->orderBy('start_date')->paginate(20);
        $fulfillments=DB::table('borrow_fulfillments')->whereIn('rental_id',$rentals->pluck('id'))
            ->get()->keyBy('rental_id');
        return view('admin.studio.deliveries',compact('rentals','fulfillments'));
    }
    public function dispatch(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $this->manager($request);
        $data=$request->validate([
            'method'=>['required',Rule::in(['delivery'])],
            'courier'=>['nullable','string','max:120'], 'tracking_number'=>['nullable','string','max:120'],
            'confirm_release'=>['accepted','required'],
        ]);
        DB::transaction(function() use($request,$rental,$data) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked=Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if(!in_array($locked->status,['reserved','confirmed'],true) ||
                $locked->payment_status!=='paid' || !$locked->rental_paid_at ||
                $locked->deposit_status!=='held' || !$locked->deposit_received_at) {
                throw ValidationException::withMessages(['release'=>'Release requires a confirmed paid rental and collected refundable deposit.']);
            }
            if (!$locked->dress_unit_id && DB::table('borrow_dress_units')
                ->where('dress_id', $locked->dress_id)->exists()) {
                throw ValidationException::withMessages([
                    'release' => 'Assign a ready physical dress unit in Smart Bookings before releasing this rental.',
                ]);
            }
            if ($locked->dress_unit_id) {
                $unit = DB::table('borrow_dress_units')->where('id', $locked->dress_unit_id)->first();
                if (!$unit || (int) $unit->dress_id !== (int) $locked->dress_id ||
                    !$unit->is_active || $unit->condition !== 'ready') {
                    throw ValidationException::withMessages(['release' => 'Assigned dress unit does not match this dress or is not ready. Inspect it in Physical Inventory before dispatch.']);
                }
                // Never release a garment already promised for overlapping dates,
                // or a unit still physically out after an overdue return.
                $overlap = Rental::query()->where('dress_id', $locked->dress_id)
                    ->whereKeyNot($locked->id)->whereIn('status', Rental::BLOCKING_STATUSES)
                    ->where(function ($units) use ($locked) {
                        $units->whereNull('dress_unit_id')->orWhere('dress_unit_id', $locked->dress_unit_id);
                    })
                    ->where(function ($query) use ($locked) {
                        $query->where(function ($dates) use ($locked) {
                            $dates->whereDate('start_date', '<=', $locked->return_date->toDateString())
                                ->whereDate('return_date', '>=', $locked->start_date->toDateString());
                        })->orWhere(function ($out) use ($locked) {
                            $out->whereIn('status', ['picked_up', 'ongoing', 'late'])
                                ->whereDate('start_date', '<=', $locked->return_date->toDateString());
                        });
                    })->exists();
                if ($overlap) {
                    throw ValidationException::withMessages(['release' => 'Physical unit conflicts with another booking or is still out. Resolve the inventory conflict first.']);
                }
            }
            if(DB::table('borrow_fulfillments')->where('rental_id',$locked->id)->whereNotNull('dispatched_at')->exists()) {
                throw ValidationException::withMessages(['release'=>'This rental has already been dispatched.']);
            }
            DB::table('borrow_fulfillments')->updateOrInsert(['rental_id'=>$locked->id], [
                'method'=>$data['method'],'courier'=>$data['courier']??null,
                'tracking_number'=>$data['tracking_number']??null,
                'dispatched_at'=>now(),'updated_at'=>now(),
            ]);
            $old=$locked->status;
            $locked->status='picked_up'; $locked->save();
            $this->log($request,'dress_dispatched',$locked,$old,'picked_up',null,$data['method']);
        },3);
        return $this->sync($sheets,$rental,'Dress release recorded.');
    }
    public function deliver(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $this->manager($request);
        DB::transaction(function()use($rental,$request){
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked=Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='picked_up' || !DB::table('borrow_fulfillments')
                ->where('rental_id',$locked->id)->whereNotNull('dispatched_at')->exists()) {
                throw ValidationException::withMessages(['delivery'=>'Dispatch first.']);
            }
            DB::table('borrow_fulfillments')->where('rental_id',$locked->id)
                ->update(['delivered_at'=>now(),'updated_at'=>now()]);
            $locked->status='ongoing';$locked->save();
            $this->log($request,'dress_delivered',$locked,'picked_up','ongoing');
        },3);
        return $this->sync($sheets,$rental,'Courier delivery recorded.');
    }
    public function receiveReturn(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $this->manager($request);
        $data=$request->validate([
            'return_condition'=>['required',Rule::in(['ready','cleaning','repair'])],
            'return_notes'=>['nullable','string','max:1000'],
            'inspected'=>['required','accepted'],
        ]);
        DB::transaction(function()use($request,$rental,$data){
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked=Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if(!in_array($locked->status,['picked_up','ongoing','late'],true)) {
                throw ValidationException::withMessages(['return_condition'=>'This booking is not currently out for rental.']);
            }
            DB::table('borrow_fulfillments')->updateOrInsert(['rental_id'=>$locked->id], [
                'returned_at'=>now(), 'return_condition'=>$data['return_condition'],
                'return_notes'=>$data['return_notes']??null,'updated_at'=>now(),
            ]);
            if ($locked->dress_unit_id) {
                // Inspection is the source of truth for physical stock condition.
                // A unit requiring cleaning or repair cannot be booked or dispatched
                // until a manager marks it Ready again.
                DB::table('borrow_dress_units')->where('id', $locked->dress_unit_id)->update([
                    'condition' => $data['return_condition'], 'updated_at' => now(),
                ]);
            }
            $previous=$locked->status;$locked->status='returned';$locked->save();
            $this->log($request,'dress_returned',$locked,$previous,'returned',null,$data['return_condition']);
        },3);
        return $this->sync($sheets,$rental,'Dress return and inspection recorded. Refund the deposit separately after actual transfer.');
    }
    public function units()
    {
        $dresses=Dress::orderBy('name')->get();
        $units=DB::table('borrow_dress_units as u')->join('dresses as d','d.id','=','u.dress_id')
            ->select('u.*','d.name as dress_name','d.size as size','d.color as color')
            ->orderBy('u.unit_code')->paginate(30);
        $commitments=Rental::whereNotNull('dress_unit_id')
            ->whereIn('status', Rental::BLOCKING_STATUSES)
            ->where(function ($query) {
                $query->whereDate('return_date', '>=', now('Asia/Manila')->toDateString())
                    ->orWhereIn('status', ['picked_up', 'ongoing', 'late']);
            })
            ->select('dress_unit_id')->selectRaw('COUNT(*) AS total')
            ->groupBy('dress_unit_id')->pluck('total','dress_unit_id');
        return view('admin.studio.units',compact('dresses','units','commitments'));
    }
    public function storeUnit(Request $request)
    {
        $this->manager($request);
        $data=$request->validate([
            'dress_id'=>['required','exists:dresses,id'],
            'unit_code'=>['required','string','max:64','alpha_dash','unique:borrow_dress_units,unit_code'],
            'condition'=>['required',Rule::in(['ready','cleaning','repair','retired'])],
            'notes'=>['nullable','string','max:1000'],
        ]);
        DB::transaction(function()use($request,$data){
            // Same lock ordering as booking checkout prevents switching between
            // legacy single-capacity and unit-managed capacity mid-booking.
            Dress::whereKey($data['dress_id'])->lockForUpdate()->firstOrFail();
            $id=DB::table('borrow_dress_units')->insertGetId([
                ...$data,'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $this->log($request,'physical_unit_created',null,null,$data['condition'],$data['unit_code'],'Unit ID '.$id);
        });
        return back()->with('success','Physical dress unit registered. Ready active units now contribute to date-based availability; unassigned historical holds still block the variant.');
    }
    public function updateUnit(Request $request, int $unit)
    {
        $this->manager($request);
        $data=$request->validate([
            'condition'=>['required',Rule::in(['ready','cleaning','repair','retired'])],
            'notes'=>['nullable','string','max:1000'],
            'is_active'=>['required','boolean'],
        ]);
        DB::transaction(function()use($request,$unit,$data){
            $record = DB::table('borrow_dress_units')->where('id', $unit)->first();
            if (!$record) abort(404);
            Dress::whereKey($record->dress_id)->lockForUpdate()->firstOrFail();
            $old = DB::table('borrow_dress_units')->where('id', $unit)->lockForUpdate()->first();
            if (!$old) abort(404);
            if (($data['condition'] !== 'ready' || !(bool) $data['is_active']) &&
                Rental::where('dress_unit_id', $unit)
                    ->whereIn('status', Rental::BLOCKING_STATUSES)
                    ->where(function ($query) {
                        $query->whereDate('return_date', '>=', now('Asia/Manila')->toDateString())
                            ->orWhereIn('status', ['picked_up', 'ongoing', 'late']);
                    })->exists()) {
                throw ValidationException::withMessages([
                    'condition' => 'This unit has active or future rental holds. Resolve or reassign those bookings before deactivating or marking it unavailable.',
                ]);
            }
            DB::table('borrow_dress_units')->where('id',$unit)->update([...$data,'updated_at'=>now()]);
            $this->log($request,'physical_unit_updated',null,$old->condition,$data['condition'],$old->unit_code);
        }, 3);
        return back()->with('success','Physical unit updated.');
    }
    public function customers(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:80']]);
        $q=Rental::query()->whereNotNull('phone')->where('phone','!=','');
        if(!empty($filter['q'])) {
            $term=addcslashes(trim($filter['q']), '%_\\');
            $q->where(fn($sub)=>$sub->where('customer_name','like','%'.$term.'%')
                ->orWhere('phone','like','%'.$term.'%'));
        }
        $customers=$q->select('phone')
            ->selectRaw('MAX(customer_name) as customer_name, COUNT(*) as bookings, MAX(created_at) as last_booking')
            ->groupBy('phone')->orderByDesc('last_booking')->paginate(25)->withQueryString();
        return view('admin.studio.customers',compact('customers','filter'));
    }
    public function notifications()
    {
        $tz = 'Asia/Manila';
        $today = now($tz)->toDateString();
        $soon = now($tz)->addDays(6)->toDateString();
        $out = ['picked_up','ongoing','late'];
        $reserved = ['reserved','confirmed'];
        $returnToday = Rental::with('dress')->whereIn('status', $out)
            ->whereDate('return_date', $today)->orderBy('return_date')->limit(30)->get();
        $readyToShip = Rental::with('dress')->whereIn('status', $reserved)
            ->where('payment_status','paid')->whereNotNull('rental_paid_at')
            ->where('deposit_status','held')->whereNotNull('deposit_received_at')
            ->whereDate('start_date','<=',$soon)
            ->whereNotIn('id', DB::table('borrow_fulfillments')
                ->select('rental_id')->whereNotNull('dispatched_at'))
            ->orderBy('start_date')->limit(30)->get();
        $upcoming = Rental::with('dress')->whereIn('status', $reserved)
            ->where('payment_status','paid')->whereNotNull('rental_paid_at')
            ->whereDate('start_date','>=',$today)->whereDate('start_date','<=',$soon)
            ->orderBy('start_date')->limit(30)->get();
        $late = Rental::with('dress')->whereIn('status', $out)
            ->whereDate('return_date','<',$today)->orderBy('return_date')->limit(30)->get();
        $depositDue = Rental::with('dress')->whereIn('status',$reserved)
            ->where('payment_status','paid')->whereNotNull('rental_paid_at')
            ->where(function($q){$q->where('deposit_status','!=','held')
                ->orWhereNull('deposit_status')->orWhereNull('deposit_received_at');})
            ->limit(30)->get();
        $unverifiedReserved = Rental::with('dress')->whereIn('status',$reserved)
            ->where(function ($q) {$q->where('payment_status','!=','paid')
                ->orWhereNull('payment_status')->orWhereNull('rental_paid_at');})
            ->latest()->limit(30)->get();
        $paymentReview = Rental::with('dress')->where('status','payment_review')
            ->latest()->limit(30)->get();
        $expiredCheckoutReview = Rental::with('dress')->where('status','pending_payment')
            ->where('payment_expires_at','<=',now())
            ->latest()->limit(30)->get();
        $offlinePending = Rental::with('dress')->where('status','pending')
            ->whereNull('paymongo_checkout_id')->latest()->limit(30)->get();
        $pendingExtensions = DB::table('borrow_rental_extensions')->where('status', 'pending')->count();
        $legacyPending = Rental::with('dress')->where('status','pending')
            ->latest()->limit(30)->get();
        $latestSync = DB::table('borrow_sync_attempts')
            ->selectRaw('MAX(id) AS id')->groupBy('rental_id');
        $syncErrors = DB::table('borrow_sync_attempts as attempts')
            ->joinSub($latestSync,'latest',fn($join)=>$join->on('latest.id','=','attempts.id'))
            ->where('attempts.succeeded',false)->orderByDesc('attempts.id')
            ->limit(10)->select('attempts.*')->get();
        return view('admin.studio.notifications',compact(
            'returnToday','readyToShip','upcoming','late','depositDue',
            'unverifiedReserved','paymentReview','expiredCheckoutReview','legacyPending','offlinePending','pendingExtensions','syncErrors'));
    }
    public function reports(Request $request)
    {
        $data=$request->validate(['year'=>['nullable','integer','between:2020,2100']]);
        $year=(int)($data['year']??now('Asia/Manila')->year);
        $monthly=[];$yearRevenue=0;
        for($month=1;$month<=12;$month++){
            $start=Carbon::create($year,$month,1,0,0,0,'Asia/Manila');
            $end=$start->copy()->addMonth();
            $value=(float)Rental::where('payment_status','paid')->whereNotNull('rental_paid_at')
                ->where('rental_paid_at','>=',$start->utc())->where('rental_paid_at','<',$end->utc())
                ->sum('rental_total');
            $monthly[]=['name'=>$start->format('M'),'total'=>$value];$yearRevenue+=$value;
        }
        $counts=[
            'bookings'=>Rental::whereYear('created_at',$year)->count(),
            'paid'=>Rental::whereYear('rental_paid_at',$year)->where('payment_status','paid')->count(),
            'refunded_deposits'=>Rental::whereYear('deposit_refunded_at',$year)->where('deposit_status','refunded')->count(),
        ];
        return view('admin.studio.reports',compact('year','monthly','yearRevenue','counts'));
    }
    public function settings(GoogleSheetsBookingSync $sheets)
    {
        $settings=DB::table('borrow_studio_settings')->pluck('value','key');
        $policy=config('borrow_terms',[]);
        $sheetsConfigured = $sheets->configured();
        return view('admin.studio.settings',compact('settings','policy','sheetsConfigured'));
    }

    public function checkSheets(Request $request, GoogleSheetsBookingSync $sheets)
    {
        $this->manager($request);
        $result = $sheets->probe();
        $result['checked_at'] = now('Asia/Manila')->format('Y-m-d H:i:s');
        return redirect()->route('admin.studio.settings')->with('sheets_probe', $result);
    }
    public function saveSettings(Request $request)
    {
        $this->owner($request);
        $data=$request->validate([
            'studio_phone'=>['nullable','string','max:80'],
            'studio_location'=>['nullable','string','max:200'],
            'pickup_instructions'=>['nullable','string','max:2000'],
        ]);
        DB::transaction(function()use($request,$data){
            foreach(['studio_phone','studio_location','pickup_instructions'] as $key){
                DB::table('borrow_studio_settings')->updateOrInsert(['key'=>$key],
                    ['value'=>trim($data[$key]??''),'created_at'=>now(),'updated_at'=>now()]);
            }
            $this->log($request,'studio_settings_updated');
        });
        return back()->with('success','Settings saved for admin reference. Pricing and storefront are unchanged.');
    }
    public function staff(Request $request)
    {
        $this->owner($request);
        $staff=User::where('is_admin',true)->orderBy('name')->get();
        return view('admin.studio.staff',compact('staff'));
    }
    public function createStaff(StoreStaffRequest $request)
    {
        $this->owner($request);
        Gate::authorize('manage-staff');
        $data=$request->validated();
        DB::transaction(function()use($request,$data){
            $user=new User();
            $user->forceFill(['name'=>$data['name'],'email'=>$data['email'],
                'password'=>Hash::make($data['password']),'is_admin'=>true,
                'borrow_role'=>$data['role'],'borrow_active'=>true])->save();
            $this->log($request,'admin_staff_created',null,null,$data['role'],null,'User ID '.$user->id);
        });
        return back()->with('success','Staff account created. Share the password privately, not through public chat.');
    }
    public function updateStaff(UpdateStaffRequest $request, User $user)
    {
        $this->owner($request);
        Gate::authorize('manage-staff');
        $data=$request->validated();
        if($user->id === $request->user()->id || $user->borrow_role === 'owner'){
            throw ValidationException::withMessages(['role'=>'Owner accounts cannot be changed here.']);
        }
        if(!$user->is_admin) abort(404);
        $old=$user->borrow_role.'/'.$user->borrow_active;
        $user->forceFill(['borrow_role'=>$data['role'],'borrow_active'=>(bool)$data['active']])->save();
        $this->log($request,'admin_staff_updated',null,$old,$data['role'].'/'.$data['active'],null,'User ID '.$user->id);
        return back()->with('success','Staff permissions updated.');
    }
    public function audit(Request $request)
    {
        $this->owner($request);
        $logs=DB::table('borrow_admin_audit_logs as a')
            ->leftJoin('users as u','u.id','=','a.admin_user_id')
            ->select('a.*','u.name as admin_name')->orderByDesc('a.id')->paginate(40);
        return view('admin.studio.audit',compact('logs'));
    }
    public function retrySync(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $result=$this->sync($sheets,$rental,'Manual retry completed.');
        $this->log($request,'sheets_sync_retried',$rental,null,null,null,'See sync-attempts table for result');
        return $result;
    }
}
