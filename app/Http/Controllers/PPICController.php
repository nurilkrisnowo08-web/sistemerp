<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PPICController extends Controller
{
    /**
     * 1. DASHBOARD UTAMA (STAMPING)
     */
    public function index(Request $request)
    {
        $date = $request->date ?? date('Y-m-d');
        $today = date('Y-m-d');
        
        $areaFilter = $request->area ?? 'all';
        
        $alertsQuery = DB::table('produksi_batches')
            ->leftJoin('line', 'produksi_batches.mesin_id', '=', 'line.id')
            ->where('produksi_batches.status', 'PROBLEM')
            ->select('produksi_batches.id', 'produksi_batches.no_produksi', 'produksi_batches.material_code', 'line.kode_Line', 'produksi_batches.keterangan', 'produksi_batches.updated_at');

        if ($areaFilter === 'small') {
            $alertsQuery->where(function($q) {
                $q->where('line.kode_Line', 'LIKE', '%C%')->orWhere('line.kode_Line', 'LIKE', '%SMALL%')->orWhere('line.nama_Line', 'LIKE', '%SMALL%');
            });
        } elseif ($areaFilter === 'big') {
            $alertsQuery->where(function($q) {
                $q->where('line.kode_Line', 'NOT LIKE', '%C%')->where('line.kode_Line', 'NOT LIKE', '%SMALL%');
            });
        }
        $alerts = $alertsQuery->get();

        $plansQuery = DB::table('production_plans')->where('plan_date', $date);
        
        if ($areaFilter === 'small') {
            $plansQuery->where(function($q) {
                $q->where('line_code', 'LIKE', '%C%')->orWhere('line_code', 'LIKE', '%SMALL%');
            });
        } elseif ($areaFilter === 'big') {
            $plansQuery->where(function($q) {
                $q->where('line_code', 'NOT LIKE', '%C%')->where('line_code', 'NOT LIKE', '%SMALL%');
            });
        }
        $plans = $plansQuery->get();

        $statusCount = ['waiting' => 0, 'running' => 0, 'completed' => 0, 'shortage' => 0];
        $chartLabels = []; $chartTargets = []; $chartActuals = [];

        foreach($plans as $p) {
            $targetPerPart = ($p->s1_plan_reg + $p->s1_plan_ot + $p->s2_plan_reg + $p->s2_plan_ot);
            
            $actualsQuery = DB::table('production_actuals')
                ->where('part_no', $p->part_no)
                ->whereDate('created_at', $date)
                ->where('line_code', '!=', 'WELDING AREA');
                
            $actualPerPart = $actualsQuery->sum('qty_ok');
            
            $p->actual_qty = (int)$actualPerPart;
            $p->plan_qty = (int)$targetPerPart;
            
            $idx = array_search($p->part_no, $chartLabels);
            if ($idx === false) {
                $chartLabels[] = $p->part_no;
                $chartTargets[] = (int)$targetPerPart;
                $chartActuals[] = (int)$actualPerPart;
            } else {
                $chartTargets[$idx] += (int)$targetPerPart;
            }

            $batchStatuses = DB::table('produksi_batches')->where('plan_id', $p->id)->pluck('status');
            $isAllBatchCompleted = $batchStatuses->isNotEmpty() && $batchStatuses->every(fn($st) => $st === 'COMPLETED');

            if ($isAllBatchCompleted || ($targetPerPart > 0 && $actualPerPart >= $targetPerPart)) { 
                $statusCount['completed']++; 
            }
            elseif ($date < $today && $actualPerPart < $targetPerPart) { 
                $statusCount['shortage']++; 
            }
            elseif ($actualPerPart > 0) { 
                $statusCount['running']++; 
            }
            else { 
                $statusCount['waiting']++; 
            }
        }

        $totalPlan = $plans->sum('plan_qty') ?: 0;
        $totalActual = $plans->sum('actual_qty') ?: 0;
        $achievementRate = $totalPlan > 0 ? round(($totalActual / $totalPlan) * 100, 1) : 0;

        $dailyLabels = []; $dailyOk = []; $dailyNg = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $dailyLabels[] = date('d M', strtotime($d));
            
            $qOk = DB::table('production_actuals')->whereDate('created_at', $d)->where('line_code', '!=', 'WELDING AREA');
            $qNg = DB::table('production_actuals')->whereDate('created_at', $d)->where('line_code', '!=', 'WELDING AREA');
            
            if ($areaFilter === 'small') {
                $qOk->where(function($q) { $q->where('line_code', 'LIKE', '%C%')->orWhere('line_code', 'LIKE', '%SMALL%'); });
                $qNg->where(function($q) { $q->where('line_code', 'LIKE', '%C%')->orWhere('line_code', 'LIKE', '%SMALL%'); });
            } elseif ($areaFilter === 'big') {
                $qOk->where(function($q) { $q->where('line_code', 'NOT LIKE', '%C%')->where('line_code', 'NOT LIKE', '%SMALL%'); });
                $qNg->where(function($q) { $q->where('line_code', 'NOT LIKE', '%C%')->where('line_code', 'NOT LIKE', '%SMALL%'); });
            }

            $dailyOk[] = $qOk->sum('qty_ok');
            $dailyNg[] = $qNg->sum('qty_ng');
        }

        $monthlyLabels = []; $monthlyOk = []; $monthlyNg = [];
        for ($i = 5; $i >= 0; $i--) {
            $mDate = date('Y-m', strtotime("-$i months"));
            $monthlyLabels[] = date('M', strtotime("-$i months"));
            
            $qOkM = DB::table('production_actuals')->where('created_at', 'LIKE', "$mDate%")->where('line_code', '!=', 'WELDING AREA');
            $qNgM = DB::table('production_actuals')->where('created_at', 'LIKE', "$mDate%")->where('line_code', '!=', 'WELDING AREA');
            
            if ($areaFilter === 'small') {
                $qOkM->where(function($q) { $q->where('line_code', 'LIKE', '%C%')->orWhere('line_code', 'LIKE', '%SMALL%'); });
                $qNgM->where(function($q) { $q->where('line_code', 'LIKE', '%C%')->orWhere('line_code', 'LIKE', '%SMALL%'); });
            } elseif ($areaFilter === 'big') {
                $qOkM->where(function($q) { $q->where('line_code', 'NOT LIKE', '%C%')->where('line_code', 'NOT LIKE', '%SMALL%'); });
                $qNgM->where(function($q) { $q->where('line_code', 'NOT LIKE', '%C%')->where('line_code', 'NOT LIKE', '%SMALL%'); });
            }

            $monthlyOk[] = $qOkM->sum('qty_ok');
            $monthlyNg[] = $qNgM->sum('qty_ng');
        }

        return view('PPIC.ppic_planning', compact(
            'plans', 'statusCount', 'achievementRate', 'date', 'totalPlan', 
            'totalActual', 'chartLabels', 'chartTargets', 'chartActuals', 
            'monthlyLabels', 'monthlyOk', 'monthlyNg', 'dailyLabels', 'dailyOk', 'dailyNg',
            'alerts', 'areaFilter' 
        ));
    }

    /**
     * 2. DAILY MPS KHUSUS BIG PRESS (LINE A, LINE B)
     */
    public function mpsIndex(Request $request)
    {
        $date = $request->date ?? date('Y-m-d');

        $availableLines = DB::table('line')
            ->where('kode_Line', 'NOT LIKE', '%C%')
            ->where('kode_Line', 'NOT LIKE', '%SMALL%')
            ->get();
        $bigLineCodes = $availableLines->pluck('kode_Line')->toArray();

        $allPlans = DB::table('production_plans')
            ->where('plan_date', $date)
            ->whereIn('line_code', $bigLineCodes)
            ->orderBy('line_code', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $totalPlanQty = 0;
        $totalWorkingHoursS1 = 0; 
        $totalWorkingHoursS2 = 0; 
        $totalDandory = 0;

        $processedPlans = collect();
        $lineFinishTimeS1 = []; 
        $lineFinishTimeS2 = [];

        foreach($allPlans as $p) {
            $cekSub = DB::table('produksi_batches')->where('plan_id', $p->id)->where('no_produksi', 'LIKE', '%-S')->exists();
            if ($cekSub) continue;

            $t_s1 = $p->s1_plan_reg + $p->s1_plan_ot;
            $t_s2 = $p->s2_plan_reg + $p->s2_plan_ot;
            $dandory = $p->dandory_time ?? 15;

            if ($t_s1 > 0) {
                $actualS1 = DB::table('production_actuals')
                    ->where('part_no', $p->part_no)->where('shift', 'Pagi')
                    ->whereDate('created_at', $date)->where('line_code', '!=', 'WELDING AREA')
                    ->sum('qty_ok');

                $dur = ($p->cap_per_hour > 0) ? ($t_s1 / $p->cap_per_hour) + ($dandory / 60) : 0;
                $start = $lineFinishTimeS1[$p->line_code] ?? "07:30";
                $finish = date('H:i', strtotime($start . " + " . round($dur * 60) . " minutes"));
                $lineFinishTimeS1[$p->line_code] = $finish;

                $item = clone $p; 
                $item->display_shift = 'S1';
                
                $bS1 = DB::table('produksi_batches')->where('plan_id', $p->id)->where('shift', 'Pagi')->first();
                $item->no_produksi = $bS1->no_produksi ?? '-';

                $item->total_target = $t_s1;
                $item->total_actual = (int)$actualS1;
                $item->balance = $t_s1 - $actualS1;
                $item->start_time = $start;
                $item->ahir_time = $finish;
                $processedPlans->push($item);

                $totalPlanQty += $t_s1;
                $totalWorkingHoursS1 += $dur; 
                $totalDandory += $dandory;
            }

            if ($t_s2 > 0) {
                $actualS2 = DB::table('production_actuals')
                    ->where('part_no', $p->part_no)->where('shift', 'Malam')
                    ->whereDate('created_at', $date)->where('line_code', '!=', 'WELDING AREA')
                    ->sum('qty_ok');

                $dur = ($p->cap_per_hour > 0) ? ($t_s2 / $p->cap_per_hour) + ($dandory / 60) : 0;
                $start = $lineFinishTimeS2[$p->line_code] ?? "19:30";
                $finish = date('H:i', strtotime($start . " + " . round($dur * 60) . " minutes"));
                $lineFinishTimeS2[$p->line_code] = $finish;

                $item = clone $p; 
                $item->display_shift = 'S2';

                $bS2 = DB::table('produksi_batches')->where('plan_id', $p->id)->where('shift', 'Malam')->first();
                $item->no_produksi = $bS2->no_produksi ?? '-';

                $item->total_target = $t_s2;
                $item->total_actual = (int)$actualS2;
                $item->balance = $t_s2 - $actualS2;
                $item->start_time = $start;
                $item->ahir_time = $finish;
                $processedPlans->push($item);

                $totalPlanQty += $t_s2;
                $totalWorkingHoursS2 += $dur; 
                $totalDandory += $dandory;
            }
        }

        $groupedPlans = $processedPlans->groupBy('line_code');
        $availableLines = DB::table('line')->get();
        $availableCustomers = DB::table('customers')->get();
        $availableParts = DB::table('parts')->select('part_no', 'part_name', 'customer_code')->orderBy('part_no', 'asc')->get();

        return view('PPIC.mps_index', compact(
            'groupedPlans', 'date', 'availableLines', 'availableCustomers', 'availableParts',
            'totalPlanQty', 'totalWorkingHoursS1', 'totalWorkingHoursS2', 'totalDandory'
        ));
    }

    /**
     * 2B. DAILY MPS KHUSUS SMALL PRESS (LINE C, SMALL PRESS)
     */
    public function mpsSmallIndex(Request $request)
    {
        $date = $request->date ?? date('Y-m-d');

        $availableLines = DB::table('line')
            ->where(function($q) {
                $q->where('kode_Line', 'LIKE', '%C%')
                  ->orWhere('kode_Line', 'LIKE', '%SMALL%')
                  ->orWhere('nama_Line', 'LIKE', '%SMALL%');
            })
            ->get();
        $smallLineCodes = $availableLines->pluck('kode_Line')->toArray();

        $allPlans = DB::table('production_plans')
            ->where('plan_date', $date)
            ->whereIn('line_code', $smallLineCodes)
            ->orderBy('line_code', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $totalPlanQty = 0;
        $totalWorkingHoursS1 = 0; 
        $totalWorkingHoursS2 = 0; 
        $totalDandory = 0;

        $processedPlans = collect();
        $lineFinishTimeS1 = []; 
        $lineFinishTimeS2 = [];

        foreach($allPlans as $p) {
            $cekSub = DB::table('produksi_batches')->where('plan_id', $p->id)->where('no_produksi', 'LIKE', '%-S')->exists();
            if ($cekSub) continue;

            $t_s1 = $p->s1_plan_reg + $p->s1_plan_ot;
            $t_s2 = $p->s2_plan_reg + $p->s2_plan_ot;
            $dandory = $p->dandory_time ?? 15;

            if ($t_s1 > 0) {
                $actualS1 = DB::table('production_actuals')
                    ->where('part_no', $p->part_no)->where('shift', 'Pagi')
                    ->whereDate('created_at', $date)->where('line_code', '!=', 'WELDING AREA')
                    ->sum('qty_ok');

                $dur = ($p->cap_per_hour > 0) ? ($t_s1 / $p->cap_per_hour) + ($dandory / 60) : 0;
                $start = $lineFinishTimeS1[$p->line_code] ?? "07:30";
                $finish = date('H:i', strtotime($start . " + " . round($dur * 60) . " minutes"));
                $lineFinishTimeS1[$p->line_code] = $finish;

                $item = clone $p; 
                $item->display_shift = 'S1';

                $bS1 = DB::table('produksi_batches')->where('plan_id', $p->id)->where('shift', 'Pagi')->first();
                $item->no_produksi = $bS1->no_produksi ?? '-';

                $item->total_target = $t_s1;
                $item->total_actual = (int)$actualS1;
                $item->balance = $t_s1 - $actualS1;
                $item->start_time = $start;
                $item->ahir_time = $finish;
                $processedPlans->push($item);

                $totalPlanQty += $t_s1;
                $totalWorkingHoursS1 += $dur; 
                $totalDandory += $dandory;
            }

            if ($t_s2 > 0) {
                $actualS2 = DB::table('production_actuals')
                    ->where('part_no', $p->part_no)->where('shift', 'Malam')
                    ->whereDate('created_at', $date)->where('line_code', '!=', 'WELDING AREA')
                    ->sum('qty_ok');

                $dur = ($p->cap_per_hour > 0) ? ($t_s2 / $p->cap_per_hour) + ($dandory / 60) : 0;
                $start = $lineFinishTimeS2[$p->line_code] ?? "19:30";
                $finish = date('H:i', strtotime($start . " + " . round($dur * 60) . " minutes"));
                $lineFinishTimeS2[$p->line_code] = $finish;

                $item = clone $p; 
                $item->display_shift = 'S2';

                $bS2 = DB::table('produksi_batches')->where('plan_id', $p->id)->where('shift', 'Malam')->first();
                $item->no_produksi = $bS2->no_produksi ?? '-';

                $item->total_target = $t_s2;
                $item->total_actual = (int)$actualS2;
                $item->balance = $t_s2 - $actualS2;
                $item->start_time = $start;
                $item->ahir_time = $finish;
                $processedPlans->push($item);

                $totalPlanQty += $t_s2;
                $totalWorkingHoursS2 += $dur; 
                $totalDandory += $dandory;
            }
        }

        $groupedPlans = $processedPlans->groupBy('line_code');
        $availableLines = DB::table('line')
            ->where(function($q) {
                $q->where('kode_Line', 'LIKE', '%C%')
                  ->orWhere('kode_Line', 'LIKE', '%SMALL%')
                  ->orWhere('nama_Line', 'LIKE', '%SMALL%');
            })
            ->get();
        $availableCustomers = DB::table('customers')->get();
        $availableParts = DB::table('parts')->select('part_no', 'part_name', 'customer_code')->orderBy('part_no', 'asc')->get();

        return view('PPIC.small_mps', compact(
            'groupedPlans', 'date', 'availableLines', 'availableCustomers', 'availableParts',
            'totalPlanQty', 'totalWorkingHoursS1', 'totalWorkingHoursS2', 'totalDandory'
        ));
    }

    /**
     * 2C. AJAX HELPER: GET PARTS BY CUSTOMER
     */
    public function getPartsByCustomer(Request $request, $customer = null)
    {
        $cust = $customer ?? $request->customer_code ?? $request->customer;
        $parts = DB::table('parts')
            ->where('customer_code', trim($cust))
            ->select('part_no', 'part_name', 'customer_code')
            ->orderBy('part_no', 'asc')
            ->get();

        return response()->json($parts);
    }

    /**
     * 3. STORE MPS STAMPING
     */
   public function mpsStore(Request $request)
    {
        DB::beginTransaction();
        try {
            $target_s1 = ($request->s1_plan_reg ?? 0) + ($request->s1_plan_ot ?? 0);
            $target_s2 = ($request->s2_plan_reg ?? 0) + ($request->s2_plan_ot ?? 0);
            $total_target = $target_s1 + $target_s2;
            $part_separator = $request->part_no_separator;

            if ($total_target <= 0) {
                throw new \Exception("Target produksi tidak boleh kosong / 0.");
            }

            $cleanPart = trim(urldecode($request->part_no));
            if (strpos($cleanPart, ' - ') !== false) {
                $cleanPart = trim(explode(' - ', $cleanPart)[0]);
            }

            $availableCoils = DB::table('rm_stocks')
                ->where(function ($q) use ($cleanPart) {
                    $q->where('material_code', $cleanPart)
                      ->orWhere('material_name', $cleanPart)
                      ->orWhereRaw("REPLACE(material_code, ' ', '') = ?", [str_replace(' ', '', $cleanPart)]);
                })
                ->where('stock_pcs', '>', 0)
                ->orderBy('id', 'asc')
                ->get()
                ->unique('coil_id');

            $cavity = 1;

            if ($availableCoils->isNotEmpty()) {
                $firstCoil = $availableCoils->first();
                $cavity = ($firstCoil && $firstCoil->cavity > 0) ? (int) $firstCoil->cavity : 1;
            } else {
                $refStock = DB::table('rm_stocks')
                    ->where(function ($q) use ($cleanPart) {
                        $q->where('material_code', $cleanPart)
                          ->orWhere('material_name', $cleanPart)
                          ->orWhereRaw("REPLACE(material_code, ' ', '') = ?", [str_replace(' ', '', $cleanPart)]);
                    })
                    ->first();

                if ($refStock) {
                    $cavity = ($refStock->cavity > 0) ? (int) $refStock->cavity : 1;

                    $availableCoils = DB::table('rm_stocks')
                        ->where('customer', trim($refStock->customer))
                        ->where(DB::raw('TRIM(spec)'), trim($refStock->spec))
                        ->where(DB::raw("REPLACE(size, ' ', '')"), str_replace(' ', '', $refStock->size))
                        ->where('stock_pcs', '>', 0)
                        ->orderBy('id', 'asc')
                        ->get()
                        ->unique('coil_id');
                }
            }

            if ($availableCoils->isEmpty()) {
                throw new \Exception("Material untuk Part No [{$cleanPart}] kosong atau tidak terdaftar!");
            }

            $firstCoil = $availableCoils->first();
            $kebutuhan_lembar = (int) ceil($total_target / $cavity);
            $total_stok_tersedia = (int) $availableCoils->sum('stock_pcs');

            if ($total_stok_tersedia < $kebutuhan_lembar) {
                throw new \Exception("❌ PLAN DITOLAK: TOTAL STOK KURANG! Butuh {$kebutuhan_lembar} Lembar, total dari seluruh bundle hanya {$total_stok_tersedia} Lembar.");
            }

            $logTimestamp = date('Y-m-d H:i:s', strtotime($request->plan_date . ' ' . date('H:i:s')));

            $planIdMain = DB::table('production_plans')->insertGetId([
                'plan_date'     => $request->plan_date,
                'part_no'       => $cleanPart,
                'customer_code' => $request->customer_code,
                'line_code'     => $request->line_code,
                'manpower'      => $request->manpower ?? 8,
                'process_qty'   => $request->process_qty ?? 4,
                'qty_lot'       => $request->qty_lot ?? 200,
                'cap_per_hour'  => $request->cap_per_hour ?? 320,
                's1_plan_reg'   => $request->s1_plan_reg ?? 0,
                's1_plan_ot'    => $request->s1_plan_ot ?? 0,
                's2_plan_reg'   => $request->s2_plan_reg ?? 0,
                's2_plan_ot'    => $request->s2_plan_ot ?? 0,
                'dandory_time'  => $request->dandory_time ?? 15,
                'created_at'    => $logTimestamp,
                'updated_at'    => now()
            ]);

            $planIdSub = null;
            if (!empty($part_separator)) {
                $planIdSub = DB::table('production_plans')->insertGetId([
                    'plan_date'     => $request->plan_date,
                    'part_no'       => $part_separator,
                    'customer_code' => $request->customer_code,
                    'line_code'     => $request->line_code,
                    'manpower'      => $request->manpower ?? 8,
                    'process_qty'   => $request->process_qty ?? 4,
                    'qty_lot'       => $request->qty_lot ?? 200,
                    'cap_per_hour'  => $request->cap_per_hour ?? 320,
                    's1_plan_reg'   => $request->s1_plan_reg ?? 0,
                    's1_plan_ot'    => $request->s1_plan_ot ?? 0,
                    's2_plan_reg'   => $request->s2_plan_reg ?? 0,
                    's2_plan_ot'    => $request->s2_plan_ot ?? 0,
                    'dandory_time'  => $request->dandory_time ?? 15,
                    'created_at'    => $logTimestamp,
                    'updated_at'    => now()
                ]);
            }

            $mesin = DB::table('line')->where('kode_Line', $request->line_code)->first();
            $mesin_id = $mesin ? $mesin->id : null;

            $qty_lembar_s1 = $target_s1 > 0 ? (int) ceil($target_s1 / $cavity) : 0;
            $qty_lembar_s2 = max(0, $kebutuhan_lembar - $qty_lembar_s1);

            $ket = !empty($part_separator) ? "PAIR_MAIN:{$part_separator}" : "AUTO-DEPLOY FROM PPIC";
            $main_suffix = !empty($part_separator) ? '-M' : '';

            $coilPool = [];
            foreach ($availableCoils as $c) {
                $coilPool[$c->coil_id] = [
                    'id'            => $c->id,
                    'coil_id'       => $c->coil_id,
                    'spec'          => $c->spec,
                    'size'          => $c->size,
                    'stock'         => (int) $c->stock_pcs,
                    'material_code' => $c->material_code
                ];
            }

            if ($qty_lembar_s1 > 0 && $mesin_id) {
                $base_prod_s1 = 'WOS-S1-' . date('YmdHis') . $main_suffix;
                $remS1 = $qty_lembar_s1;

                foreach ($coilPool as $cKey => &$cData) {
                    if ($remS1 <= 0) break;
                    if ($cData['stock'] <= 0) continue;

                    $take = min($cData['stock'], $remS1);
                    $cData['stock'] -= $take;
                    $remS1 -= $take;

                    DB::table('rm_stocks')
                        ->where('coil_id', trim($cData['coil_id']))
                        ->where('spec', $cData['spec'])
                        ->where('size', $cData['size'])
                        ->decrement('stock_pcs', $take);

                    DB::table('rm_production_logs')->insert([
                        'rm_stock_id'   => $cData['id'],
                        'material_code' => $cleanPart,
                        'pcs_used'      => $take,
                        'no_produksi'   => $base_prod_s1,
                        'created_at'    => $logTimestamp
                    ]);
                }
                unset($cData);

                DB::table('produksi_batches')->insert([
                    'no_produksi'   => $base_prod_s1,
                    'plan_id'       => $planIdMain,
                    'shift'         => 'Pagi',
                    'mesin_id'      => $mesin_id,
                    'rm_stock_id'   => $firstCoil->id,
                    'material_code' => $cleanPart,
                    'qty_ambil_pcs' => $qty_lembar_s1,
                    'cavity'        => $cavity,
                    'status'        => 'PROSES',
                    'keterangan'    => $ket,
                    'created_at'    => $logTimestamp,
                    'updated_at'    => now()
                ]);

                if ($planIdSub) {
                    $subNoProdS1 = substr($base_prod_s1, 0, strrpos($base_prod_s1, '-')) . '-S';
                    DB::table('produksi_batches')->insert([
                        'no_produksi'   => $subNoProdS1,
                        'plan_id'       => $planIdSub,
                        'shift'         => 'Pagi',
                        'mesin_id'      => $mesin_id,
                        'rm_stock_id'   => 0,
                        'material_code' => $part_separator,
                        'qty_ambil_pcs' => 0,
                        'cavity'        => 1,
                        'status'        => 'PROSES',
                        'keterangan'    => $ket,
                        'created_at'    => $logTimestamp,
                        'updated_at'    => now()
                    ]);
                }
            }

            if ($qty_lembar_s2 > 0 && $mesin_id) {
                $base_prod_s2 = 'WOS-S2-' . date('YmdHis', strtotime('+1 second')) . $main_suffix;
                $remS2 = $qty_lembar_s2;

                foreach ($coilPool as $cKey => &$cData) {
                    if ($remS2 <= 0) break;
                    if ($cData['stock'] <= 0) continue;

                    $take = min($cData['stock'], $remS2);
                    $cData['stock'] -= $take;
                    $remS2 -= $take;

                    DB::table('rm_stocks')
                        ->where('coil_id', trim($cData['coil_id']))
                        ->where('spec', $cData['spec'])
                        ->where('size', $cData['size'])
                        ->decrement('stock_pcs', $take);

                    DB::table('rm_production_logs')->insert([
                        'rm_stock_id'   => $cData['id'],
                        'material_code' => $cleanPart,
                        'pcs_used'      => $take,
                        'no_produksi'   => $base_prod_s2,
                        'created_at'    => $logTimestamp
                    ]);
                }
                unset($cData);

                DB::table('produksi_batches')->insert([
                    'no_produksi'   => $base_prod_s2,
                    'plan_id'       => $planIdMain,
                    'shift'         => 'Malam',
                    'mesin_id'      => $mesin_id,
                    'rm_stock_id'   => $firstCoil->id,
                    'material_code' => $cleanPart,
                    'qty_ambil_pcs' => $qty_lembar_s2,
                    'cavity'        => $cavity,
                    'status'        => 'PROSES',
                    'keterangan'    => $ket,
                    'created_at'    => $logTimestamp,
                    'updated_at'    => now()
                ]);

                if ($planIdSub) {
                    $subNoProdS2 = substr($base_prod_s2, 0, strrpos($base_prod_s2, '-')) . '-S';
                    DB::table('produksi_batches')->insert([
                        'no_produksi'   => $subNoProdS2,
                        'plan_id'       => $planIdSub,
                        'shift'         => 'Malam',
                        'mesin_id'      => $mesin_id,
                        'rm_stock_id'   => 0,
                        'material_code' => $part_separator,
                        'qty_ambil_pcs' => 0,
                        'cavity'        => 1,
                        'status'        => 'PROSES',
                        'keterangan'    => $ket,
                        'created_at'    => $logTimestamp,
                        'updated_at'    => now()
                    ]);
                }
            }

            DB::commit();
            return redirect()->back()->with('success', "✅ Jadwal Berhasil Dideploy! Total {$kebutuhan_lembar} Lembar dipotong otomatis dari RM.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    /**
     * 4. UPDATE & REVISI WOS STAMPING
     */
    public function updateWos(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $plan = DB::table('production_plans')->where('id', $id)->first();
            if (!$plan) throw new \Exception("Schedule tidak ditemukan.");

            $existingBatches = DB::table('produksi_batches')->where('plan_id', $id)->get();
            
            $isStarted = $existingBatches->contains(function($b) {
                return $b->qty_hasil_ok > 0 || $b->qty_hasil_ng > 0 || $b->status === 'COMPLETED';
            });

            if ($isStarted) {
                throw new \Exception("❌ REVISI DITOLAK! WOS ini sudah mulai dikerjakan (Aktual > 0) atau sudah ditutup.");
            }

            $sampleBatch = $existingBatches->first();
            $suffix = '';
            
            $baseNoProdS1 = 'WOS-S1-REV-' . date('YmdHis');
            $baseNoProdS2 = 'WOS-S2-REV-' . date('YmdHis', strtotime('+1 sec'));

            if ($sampleBatch) {
                $noProd = $sampleBatch->no_produksi ?? '';
                if (str_ends_with($noProd, '-M')) $suffix = '-M';
                if (str_ends_with($noProd, '-S')) $suffix = '-S';
                
                $b1 = $existingBatches->where('shift', 'Pagi')->first();
                if ($b1 && isset($b1->no_produksi)) $baseNoProdS1 = $b1->no_produksi;
                
                $b2 = $existingBatches->where('shift', 'Malam')->first();
                if ($b2 && isset($b2->no_produksi)) $baseNoProdS2 = $b2->no_produksi;
            }
            $is_separating_sub = ($suffix === '-S');

            $revCount = 1;
            if ($sampleBatch && isset($sampleBatch->keterangan) && preg_match('/\(R(\d+)\)/', $sampleBatch->keterangan, $matches)) {
                $revCount = (int)$matches[1] + 1;
            }
            $keteranganRev = "DIREVISI PPIC (R{$revCount})";

            $old_target_s1 = $plan->s1_plan_reg + $plan->s1_plan_ot;
            $old_target_s2 = $plan->s2_plan_reg + $plan->s2_plan_ot;
            $old_total = $old_target_s1 + $old_target_s2;

            $new_target_s1 = (int)($request->s1_plan_reg ?? 0) + (int)($request->s1_plan_ot ?? 0);
            $new_target_s2 = (int)($request->s2_plan_reg ?? 0) + (int)($request->s2_plan_ot ?? 0);
            $new_total = $new_target_s1 + $new_target_s2;

            $logTimestamp = date('Y-m-d H:i:s', strtotime($plan->plan_date . ' ' . date('H:i:s')));
            $cleanPart = trim($plan->part_no);

            $availableStocks = DB::table('rm_stocks')
                ->where(function($q) use ($cleanPart) {
                    $q->where('material_code', $cleanPart)
                      ->orWhere('material_name', $cleanPart)
                      ->orWhereRaw("REPLACE(material_code, ' ', '') = ?", [str_replace(' ', '', $cleanPart)]);
                })
                ->get()
                ->unique('coil_id');

            if ($availableStocks->isEmpty()) {
                $refStock = DB::table('rm_stocks')->where('material_code', $cleanPart)->first();
                if ($refStock) {
                    $availableStocks = DB::table('rm_stocks')
                        ->where('customer', trim($refStock->customer))
                        ->where(DB::raw('TRIM(spec)'), trim($refStock->spec))
                        ->where(DB::raw("REPLACE(size, ' ', '')"), str_replace(' ', '', $refStock->size))
                        ->get()
                        ->unique('coil_id');
                }
            }
            $firstStock = $availableStocks->first();

            // 1. REVISI JADI 0
            if ($new_total <= 0) {
                if (!$is_separating_sub) {
                    $batchNumbers = $existingBatches->pluck('no_produksi')->toArray();
                    $usedLogs = DB::table('rm_production_logs')->whereIn('no_produksi', $batchNumbers)->get();

                    if ($usedLogs->isNotEmpty()) {
                        foreach ($usedLogs as $log) {
                            $refCoil = DB::table('rm_stocks')->where('id', $log->rm_stock_id)->first();
                            if ($refCoil) {
                                DB::table('rm_stocks')->whereRaw("REPLACE(coil_id, ' ', '') = ?", [str_replace(' ', '', $refCoil->coil_id)])->increment('stock_pcs', $log->pcs_used);
                                DB::table('rm_incoming_logs')->insert([
                                    'rm_stock_id'   => $refCoil->id, 'material_code' => $plan->part_no, 'pcs_in' => $log->pcs_used,
                                    'source'        => 'return', 'no_produksi' => 'REV-CANCEL-' . date('YmdHis'), 'created_at' => $logTimestamp
                                ]);
                            }
                        }
                        DB::table('rm_production_logs')->whereIn('no_produksi', $batchNumbers)->delete();
                    } else {
                        foreach ($existingBatches as $b) {
                            if ($b->qty_ambil_pcs > 0 && $b->rm_stock_id > 0) {
                                $refCoil = DB::table('rm_stocks')->where('id', $b->rm_stock_id)->first();
                                if ($refCoil) {
                                    DB::table('rm_stocks')->whereRaw("REPLACE(coil_id, ' ', '') = ?", [str_replace(' ', '', $refCoil->coil_id)])->increment('stock_pcs', $b->qty_ambil_pcs);
                                    DB::table('rm_incoming_logs')->insert([
                                        'rm_stock_id'   => $refCoil->id, 'material_code' => $plan->part_no, 'pcs_in' => $b->qty_ambil_pcs,
                                        'source'        => 'return', 'no_produksi' => 'REV-CANCEL-' . date('YmdHis'), 'created_at' => $logTimestamp
                                    ]);
                                }
                            }
                        }
                    }
                }

                foreach ($existingBatches as $eb) {
                    $ebNoProd = $eb->no_produksi ?? '';
                    if (str_ends_with($ebNoProd, '-M')) {
                        $timePrefix = substr($ebNoProd, 0, strrpos($ebNoProd, '-'));
                        $subBatch = DB::table('produksi_batches')->where('no_produksi', $timePrefix . '-S')->first();
                        if ($subBatch) {
                            DB::table('production_plans')->where('id', $subBatch->plan_id)->delete();
                            DB::table('produksi_batches')->where('id', $subBatch->id)->delete();
                        }
                    }
                }

                DB::table('produksi_batches')->where('plan_id', $id)->delete();
                DB::table('production_plans')->where('id', $id)->delete();

                DB::commit();
                return redirect()->back()->with('success', "✅ Jadwal Berhasil Dibatalkan (Target 0). Seluruh lembar material dikembalikan ke Gudang RM!");
            }

            // 2. REVISI BERUBAH JUMLAH
            if (!$is_separating_sub) {
                if (!$firstStock) throw new \Exception("Database Material untuk part [{$plan->part_no}] tidak terdeteksi!");

                $cavity = $firstStock->cavity > 0 ? $firstStock->cavity : 1;
                $old_lembar = ceil($old_total / $cavity);
                $new_lembar = ceil($new_total / $cavity);
                $selisih_lembar = $new_lembar - $old_lembar;
                $totalStockNow = $availableStocks->sum('stock_pcs');

                if ($selisih_lembar > 0) {
                    if ($totalStockNow < $selisih_lembar) throw new \Exception("❌ REVISI DITOLAK! Sisa total stok hanya {$totalStockNow}.");
                    $remAdd = $selisih_lembar;
                    foreach ($availableStocks as $stk) {
                        if ($remAdd <= 0) break;
                        if ($stk->stock_pcs <= 0) continue;
                        $take = min($stk->stock_pcs, $remAdd);
                        DB::table('rm_stocks')->where('coil_id', trim($stk->coil_id))->decrement('stock_pcs', $take);
                        DB::table('rm_production_logs')->insert(['rm_stock_id' => $stk->id, 'material_code' => $plan->part_no, 'pcs_used' => $take, 'no_produksi' => $baseNoProdS1, 'created_at' => $logTimestamp]);
                        $remAdd -= $take;
                    }
                } elseif ($selisih_lembar < 0) {
                    $raw_return = abs($selisih_lembar);
                    $remReturn = $raw_return;
                    $usedLogs = DB::table('rm_production_logs')->whereIn('no_produksi', $existingBatches->pluck('no_produksi'))->orderBy('id', 'desc')->get();

                    foreach ($usedLogs as $log) {
                        if ($remReturn <= 0) break;
                        $refCoil = DB::table('rm_stocks')->where('id', $log->rm_stock_id)->first();
                        if ($refCoil) {
                            $ret = min($log->pcs_used, $remReturn);
                            DB::table('rm_stocks')->where('coil_id', trim($refCoil->coil_id))->increment('stock_pcs', $ret);
                            DB::table('rm_incoming_logs')->insert(['rm_stock_id' => $refCoil->id, 'material_code' => $plan->part_no, 'pcs_in' => $ret, 'source' => 'return', 'no_produksi' => 'REV-RTN-' . date('YmdHis'), 'created_at' => $logTimestamp]);
                            $remReturn -= $ret;
                        }
                    }

                    if ($remReturn > 0 && $firstStock) {
                        DB::table('rm_stocks')->where('coil_id', trim($firstStock->coil_id))->increment('stock_pcs', $remReturn);
                        DB::table('rm_incoming_logs')->insert(['rm_stock_id' => $firstStock->id, 'material_code' => $plan->part_no, 'pcs_in' => $remReturn, 'source' => 'return', 'no_produksi' => 'REV-RTN-' . date('YmdHis'), 'created_at' => $logTimestamp]);
                    }
                }
                $rm_stock_id = $firstStock->id;
            } else {
                $cavity = 1; $rm_stock_id = 0; $selisih_lembar = 0;
            }

            DB::table('production_plans')->where('id', $id)->update([
                's1_plan_reg'  => $request->s1_plan_reg ?? 0, 's1_plan_ot'   => $request->s1_plan_ot ?? 0,
                's2_plan_reg'  => $request->s2_plan_reg ?? 0, 's2_plan_ot'   => $request->s2_plan_ot ?? 0,
                'cap_per_hour' => $request->cap_per_hour ?? $plan->cap_per_hour, 'dandory_time' => $request->dandory_time ?? $plan->dandory_time, 
                'updated_at'   => now()
            ]);

            $qty_lembar_s1 = $is_separating_sub ? 0 : ceil($new_target_s1 / $cavity);
            $qty_lembar_s2 = $is_separating_sub ? 0 : max(0, ceil($new_total / $cavity) - $qty_lembar_s1);
            
            $mesin = DB::table('line')->where('kode_Line', $request->line_code ?? $plan->line_code)->first();
            $mesin_id = $mesin ? $mesin->id : ($sampleBatch ? $sampleBatch->mesin_id : null);

            $bS1 = $existingBatches->where('shift', 'Pagi')->first();
            if ($new_target_s1 > 0) {
                if ($bS1) {
                    DB::table('produksi_batches')->where('id', $bS1->id)->update([
                        'qty_ambil_pcs' => $qty_lembar_s1, 'keterangan' => $keteranganRev, 'mesin_id' => $mesin_id, 'updated_at' => now()
                    ]);
                } else {
                    DB::table('produksi_batches')->insert([
                        'no_produksi' => $baseNoProdS1, 'plan_id' => $id, 'shift' => 'Pagi', 'mesin_id' => $mesin_id,
                        'rm_stock_id' => $rm_stock_id, 'material_code' => $plan->part_no, 'qty_ambil_pcs' => $qty_lembar_s1, 'cavity' => $cavity,
                        'status' => 'PROSES', 'keterangan' => $keteranganRev, 'created_at' => $logTimestamp, 'updated_at' => now()
                    ]);
                }
            } else {
                if ($bS1) DB::table('produksi_batches')->where('id', $bS1->id)->delete();
            }

            $bS2 = $existingBatches->where('shift', 'Malam')->first();
            if ($new_target_s2 > 0) {
                if ($bS2) {
                    DB::table('produksi_batches')->where('id', $bS2->id)->update([
                        'qty_ambil_pcs' => $qty_lembar_s2, 'keterangan' => $keteranganRev, 'mesin_id' => $mesin_id, 'updated_at' => now()
                    ]);
                } else {
                    DB::table('produksi_batches')->insert([
                        'no_produksi' => $baseNoProdS2, 'plan_id' => $id, 'shift' => 'Malam', 'mesin_id' => $mesin_id,
                        'rm_stock_id' => $rm_stock_id, 'material_code' => $plan->part_no, 'qty_ambil_pcs' => $qty_lembar_s2, 'cavity' => $cavity,
                        'status' => 'PROSES', 'keterangan' => $keteranganRev, 'created_at' => $logTimestamp, 'updated_at' => now()
                    ]);
                }
            } else {
                if ($bS2) DB::table('produksi_batches')->where('id', $bS2->id)->delete();
            }

            DB::commit();
            return redirect()->back()->with('success', "Revisi Ke-{$revCount} Sukses! Target produksi WOS berhasil diperbarui.");
        } catch (\Exception $e) {
            DB::rollBack(); return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * 5. PRINT WOS STAMPING
     */
    public function printWos($date, $shift, $line_code)
    {
        $plansS1 = DB::table('production_plans')->where('plan_date', $date)->where('line_code', $line_code)->where(DB::raw('s1_plan_reg + s1_plan_ot'), '>', 0)->orderBy('id', 'asc')->get();
        $plansS2 = DB::table('production_plans')->where('plan_date', $date)->where('line_code', $line_code)->where(DB::raw('s2_plan_reg + s2_plan_ot'), '>', 0)->orderBy('id', 'asc')->get();

        if ($plansS1->isEmpty() && $plansS2->isEmpty()) return redirect()->back()->with('error', 'Tidak ada jadwal di mesin ini untuk dicetak.');

        $planIds = collect()->merge($plansS1)->merge($plansS2)->pluck('id')->unique()->toArray();
        $batches = DB::table('produksi_batches')
            ->leftJoin('rm_stocks', 'produksi_batches.rm_stock_id', '=', 'rm_stocks.id')
            ->whereIn('produksi_batches.plan_id', $planIds)
            ->select('produksi_batches.*', 'rm_stocks.coil_id', 'rm_stocks.spec', 'rm_stocks.size', 'rm_stocks.material_name')
            ->get();

        $plansS1 = $plansS1->filter(function($plan) use ($batches) {
            $batchData = $batches->where('plan_id', $plan->id)->where('shift', 'Pagi')->first();
            if ($batchData) {
                $plan->no_produksi = $batchData->no_produksi ?? '-';
                $plan->keterangan = $batchData->keterangan;
                $plan->actual_ok = $batchData->qty_hasil_ok ?? 0;
                $plan->actual_ng = $batchData->qty_hasil_ng ?? 0;
                $plan->actual_start = $batchData->created_at ? date('H:i', strtotime($batchData->created_at)) : '';
                $plan->actual_end = ($batchData->status == 'COMPLETED') ? date('H:i', strtotime($batchData->updated_at)) : '';
            } else {
                $plan->no_produksi = '-';
                $plan->actual_ok = 0; $plan->actual_ng = 0; $plan->actual_start = ''; $plan->actual_end = '';
            }
            return true;
        })->values();

        $plansS2 = $plansS2->filter(function($plan) use ($batches) {
            $batchData = $batches->where('plan_id', $plan->id)->where('shift', 'Malam')->first();
            if ($batchData) {
                $plan->no_produksi = $batchData->no_produksi ?? '-';
                $plan->keterangan = $batchData->keterangan;
                $plan->actual_ok = $batchData->qty_hasil_ok ?? 0;
                $plan->actual_ng = $batchData->qty_hasil_ng ?? 0;
                $plan->actual_start = $batchData->created_at ? date('H:i', strtotime($batchData->created_at)) : '';
                $plan->actual_end = ($batchData->status == 'COMPLETED') ? date('H:i', strtotime($batchData->updated_at)) : '';
            } else {
                $plan->no_produksi = '-';
                $plan->actual_ok = 0; $plan->actual_ng = 0; $plan->actual_start = ''; $plan->actual_end = '';
            }
            return true;
        })->values();

        return view('PPIC.print_wos', compact('plansS1', 'plansS2', 'batches', 'date', 'line_code'));
    }

    /**
     * 5B. PRINT WOS BUNDLE
     */
    public function printWosBundle($date)
    {
        $allPlans = DB::table('production_plans')->where('plan_date', $date)->where(DB::raw('s1_plan_reg + s1_plan_ot + s2_plan_reg + s2_plan_ot'), '>', 0)->orderBy('id', 'asc')->get();
        if ($allPlans->isEmpty()) return redirect()->back()->with('error', 'Belum ada jadwal produksi pada tanggal ini untuk dicetak.');

        $planIds = $allPlans->pluck('id')->toArray();
        $batches = DB::table('produksi_batches')
            ->leftJoin('rm_stocks', 'produksi_batches.rm_stock_id', '=', 'rm_stocks.id')
            ->whereIn('produksi_batches.plan_id', $planIds)
            ->select('produksi_batches.*', 'rm_stocks.coil_id', 'rm_stocks.spec', 'rm_stocks.size', 'rm_stocks.material_name')
            ->get();

        $allPlansFiltered = $allPlans->filter(function($plan) use ($batches) {
            $batchDataPagi = $batches->where('plan_id', $plan->id)->where('shift', 'Pagi')->first();
            $batchDataMalam = $batches->where('plan_id', $plan->id)->where('shift', 'Malam')->first();
            
            $pagiProd = $batchDataPagi->no_produksi ?? '';
            $malamProd = $batchDataMalam->no_produksi ?? '';
            
            if (str_ends_with($pagiProd, '-S') || str_ends_with($malamProd, '-S')) {
                return false;
            }

            $plan->no_produksi_s1 = $batchDataPagi->no_produksi ?? '-';
            $plan->no_produksi_s2 = $batchDataMalam->no_produksi ?? '-';
            return true;
        });

        $bigPlans = $allPlansFiltered->filter(function($p) { $code = strtoupper($p->line_code); return !str_contains($code, 'C') && !str_contains($code, 'SMALL'); })->values();
        $smallPlans = $allPlansFiltered->filter(function($p) { $code = strtoupper($p->line_code); return str_contains($code, 'C') || str_contains($code, 'SMALL'); })->values();

        return view('PPIC.print_wos_bundle', compact('bigPlans', 'smallPlans', 'batches', 'date'));
    }

    /**
     * 6. PRINT SURAT SERAH TERIMA MATERIAL (BPRM) - BIG PRESS
     */
    public function printSerahTerima($date, $shift, $line_code)
    {
        $planIds = DB::table('production_plans')->where('plan_date', $date)->where('line_code', $line_code)->pluck('id');

        $batchesRaw = DB::table('produksi_batches')
            ->leftJoin('parts', 'produksi_batches.material_code', '=', 'parts.part_no')
            ->whereIn('produksi_batches.plan_id', $planIds)
            ->where('produksi_batches.no_produksi', 'NOT LIKE', '%-S')
            ->select('produksi_batches.*', 'parts.part_name', 'parts.customer_code as part_cust')
            ->orderBy('produksi_batches.id', 'asc')
            ->get();

        if ($batchesRaw->isEmpty()) return redirect()->back()->with('error', 'Belum ada Material Request untuk mesin ini.');

        $allBatches = collect();

        foreach ($batchesRaw as $batch) {
            $subPartNo = null;
            $subPartName = null;

            $bNoProd = $batch->no_produksi ?? '';
            $bKet = $batch->keterangan ?? '';

            if (str_ends_with($bNoProd, '-M')) {
                $timePrefix = substr($bNoProd, 0, strrpos($bNoProd, '-'));
                $subBatch = DB::table('produksi_batches')->where('no_produksi', $timePrefix . '-S')->first();
                if ($subBatch) {
                    $subPartNo = $subBatch->material_code;
                    $subPartName = DB::table('parts')->where('part_no', $subPartNo)->value('part_name');
                }
            } elseif (strpos($bKet, 'PAIR_MAIN:') === 0) {
                $subPartNo = str_replace('PAIR_MAIN:', '', $bKet);
                $subPartName = DB::table('parts')->where('part_no', $subPartNo)->value('part_name');
            }

            $displayPartNo = $subPartNo ? "{$batch->material_code} / {$subPartNo}" : $batch->material_code;
            $displayPartName = $subPartName ? ($batch->part_name . " / " . $subPartName) : ($batch->part_name ?? $batch->material_code);

            $coilsUsed = DB::table('rm_production_logs')
                ->leftJoin('rm_stocks', 'rm_production_logs.rm_stock_id', '=', 'rm_stocks.id')
                ->where('rm_production_logs.no_produksi', $bNoProd)
                ->select(
                    DB::raw('GROUP_CONCAT(DISTINCT rm_stocks.coil_id SEPARATOR ", ") as coil_id'),
                    DB::raw('MAX(rm_stocks.spec) as spec'),
                    DB::raw('MAX(rm_stocks.size) as size'),
                    DB::raw('MAX(rm_stocks.material_name) as material_name'),
                    DB::raw('MAX(rm_stocks.customer) as stock_cust'),
                    DB::raw('GROUP_CONCAT(DISTINCT rm_stocks.no_surat_jalan SEPARATOR ", ") as stock_sj'),
                    DB::raw('SUM(rm_production_logs.pcs_used) as total_used')
                )
                ->groupBy('rm_production_logs.no_produksi')
                ->first();

            if ($coilsUsed && $coilsUsed->total_used > 0) {
                $item = clone $batch;
                $item->qty_ambil_pcs = $coilsUsed->total_used;
                $item->coil_id = $coilsUsed->coil_id;
                $item->spec = $coilsUsed->spec;
                $item->size = $coilsUsed->size;
                $item->material_name = $coilsUsed->material_name;
                $item->customer_code = $batch->part_cust ?? $coilsUsed->stock_cust ?? 'SAI';
                $item->display_part_no = $displayPartNo;
                $item->display_part_name = $displayPartName;

                if (!empty($coilsUsed->stock_sj) && $coilsUsed->stock_sj !== '-') {
                    $item->no_surat_jalan = $coilsUsed->stock_sj;
                } else {
                    $incomingSj = DB::table('rm_incoming_logs')->where('rm_stock_id', $coilsUsed->rm_stock_id ?? 0)->where('source', 'supplier')->orderBy('id', 'desc')->value('no_produksi');
                    $item->no_surat_jalan = $incomingSj ?? '-';
                }
                $allBatches->push($item);
            } else {
                $stockData = DB::table('rm_stocks')->where('id', $batch->rm_stock_id)->first();
                $item = clone $batch;
                $item->coil_id = $stockData->coil_id ?? '-';
                $item->spec = $stockData->spec ?? '-';
                $item->size = $stockData->size ?? '-';
                $item->customer_code = $batch->part_cust ?? $stockData->customer ?? 'SAI';
                $item->display_part_no = $displayPartNo;
                $item->display_part_name = $displayPartName;
                $item->no_surat_jalan = $stockData->no_surat_jalan ?? '-';
                $allBatches->push($item);
            }
        }

        $batchesS1 = $allBatches->filter(fn($b) => in_array($b->shift, ['Pagi', 'S1', 'Shift 1']))->values();
        $batchesS2 = $allBatches->filter(fn($b) => in_array($b->shift, ['Malam', 'S2', 'Shift 2']))->values();
        $batches = $allBatches;

        return view('PPIC.print_serah_terima', compact('batches', 'batchesS1', 'batchesS2', 'date', 'shift', 'line_code'));
    }

    /**
     * 7. QUALITY HUB
     */
    public function qualityHub(Request $request)
    {
        $date = $request->date ?? date('Y-m-d');
        $sumStamping = DB::table('production_actuals')->whereDate('created_at', $date)->where('line_code', 'NOT LIKE', 'W-%')->where('line_code', '!=', 'WELDING AREA')->select(DB::raw('SUM(qty_ok) as total_ok'), DB::raw('SUM(qty_ng) as total_ng'))->first();
        $ngStamping = DB::table('production_ng_logs')->select('ng_type', DB::raw('SUM(qty) as total'))->whereDate('created_at', $date)->whereNotIn('ng_type', function($q) { $q->select('ng_name')->from('master_ngs')->where('category', 'WELDING'); })->groupBy('ng_type')->orderBy('total', 'DESC')->get();
        $detailStamping = DB::table('production_actuals')->whereDate('created_at', $date)->where('line_code', 'NOT LIKE', 'W-%')->where('line_code', '!=', 'WELDING AREA')->get();
        
        foreach($detailStamping as $d) {
            $d->batches = DB::table('produksi_batches')->leftJoin('line', 'produksi_batches.mesin_id', '=', 'line.id')->where('material_code', $d->part_no)->where('shift', $d->shift)->whereDate('produksi_batches.created_at', $date)->select('no_produksi', 'qty_ambil_pcs', 'qty_hasil_ok', 'qty_hasil_ng', 'kode_Line')->get();
        }
        return view('PPIC.quality_hub', compact('date', 'sumStamping', 'ngStamping', 'detailStamping'));
    }

    public function getBatchNGDetails($no_produksi)
    {
        $details = DB::table('production_ng_logs')->where('no_produksi', $no_produksi)->select('ng_type', 'qty')->get();
        if($details->isEmpty()){ $details = DB::table('welding_ng_logs')->where('no_produksi', $no_produksi)->select('ng_type', 'qty')->get(); }
        return response()->json($details);
    }

    /**
     * 8. WELDING DASHBOARD
     */
    public function weldingIndex(Request $request)
    {
        $start_date = $request->start_date ?? date('Y-m-d');
        $end_date = $request->end_date ?? date('Y-m-d');

        $alerts = DB::table('welding_batches')
            ->leftJoin('line_welding', 'welding_batches.line_id', '=', 'line_welding.id')
            ->where('welding_batches.status', 'PROBLEM')
            ->select('welding_batches.*', 'line_welding.kode_line', 'welding_batches.updated_at as jam_lapor')
            ->get();

        $plans = DB::table('welding_plans')->whereBetween('plan_date', [$start_date, $end_date])->get();
        
        $chartLabels = []; $chartTargets = []; $chartActuals = [];
        foreach($plans as $p) {
            $actual = DB::table('welding_actuals')
                ->where('part_no', $p->part_no)
                ->whereBetween(DB::raw('DATE(created_at)'), [$start_date, $end_date])
                ->sum('qty_ok');
            
            $target = (int)($p->s1_plan_reg + $p->s1_plan_ot + $p->s2_plan_reg + $p->s2_plan_ot);
            
            $chartLabels[] = $p->part_no;
            $chartTargets[] = $target;
            $chartActuals[] = (int)$actual;
        }

        $totalPlan = array_sum($chartTargets);
        $totalActual = array_sum($chartActuals);
        $totalNg = DB::table('welding_actuals')
                    ->whereBetween(DB::raw('DATE(created_at)'), [$start_date, $end_date])
                    ->sum('qty_ng');
        
        $achievementRate = $totalPlan > 0 ? round(($totalActual / $totalPlan) * 100, 1) : 0;

        $dailyLabels = []; $dailyOk = []; $dailyNg = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("$end_date -$i days"));
            $dailyLabels[] = date('d M', strtotime($d));
            $dailyOk[] = (int)DB::table('welding_actuals')->whereDate('created_at', $d)->sum('qty_ok');
            $dailyNg[] = (int)DB::table('welding_actuals')->whereDate('created_at', $d)->sum('qty_ng');
        }

        $monthlyOk = []; $monthlyLabels = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("$end_date -$i days"));
            $monthlyOk[] = (int)DB::table('welding_actuals')->whereDate('created_at', $d)->sum('qty_ok');
        }

        return view('PPIC.welding_planning', compact(
            'plans', 'achievementRate', 'start_date', 'end_date', 'totalPlan', 'totalActual', 'totalNg', 
            'alerts', 'chartLabels', 'chartTargets', 'chartActuals', 'dailyLabels', 'dailyOk', 'dailyNg', 'monthlyOk'
        ));
    }

    /**
     * 9. WELDING MPS (GABUNG SHIFT 1 & SHIFT 2 DALAM 1 TAMPILAN, 1 WOS & 1 BPRM)
     */
    public function weldingMps(Request $request)
    {
        $date = $request->date ?? date('Y-m-d');
        $shiftParam = 'ALL';

        $plans = DB::table('welding_plans')
            ->where('welding_plans.plan_date', $date)
            ->where(DB::raw('welding_plans.s1_plan_reg + welding_plans.s1_plan_ot + welding_plans.s2_plan_reg + welding_plans.s2_plan_ot'), '>', 0)
            ->leftJoin('parts', 'welding_plans.part_no', '=', 'parts.part_no')
            ->select('welding_plans.*', 'parts.part_name')
            ->orderBy('welding_plans.line_code', 'asc')
            ->orderBy('welding_plans.id', 'asc')
            ->get();

        $totalPlanQty = 0;
        $totalWorkingHours = 0;
        $totalDandory = 0;
        $lineFinishTime = [];

        foreach ($plans as $plan) {
            $t_s1 = (int)($plan->s1_plan_reg + $plan->s1_plan_ot);
            $t_s2 = (int)($plan->s2_plan_reg + $plan->s2_plan_ot);
            $totalTarget = $t_s1 + $t_s2;

            // Filter aktual sesuai Shift & Station masing-masing plan
            $actualQuery = DB::table('welding_actuals')
                ->where('part_no', $plan->part_no)
                ->whereDate('created_at', $date);

            if (Schema::hasColumn('welding_actuals', 'line_code')) {
                $actualQuery->where('line_code', $plan->line_code);
            }

            if ($t_s1 > 0 && $t_s2 == 0) {
                $actualQuery->where('shift', 'Pagi');
            } elseif ($t_s2 > 0 && $t_s1 == 0) {
                $actualQuery->where('shift', 'Malam');
            }

            $actual = $actualQuery->sum('qty_ok');

            $plan->total_actual = (int)$actual;
            $plan->total_target = $totalTarget;
            $plan->balance = $plan->total_target - $plan->total_actual;

            if ($t_s1 > 0 && $t_s2 > 0) {
                $plan->display_shift = 'S1 & S2';
            } elseif ($t_s1 > 0) {
                $plan->display_shift = 'S1';
            } else {
                $plan->display_shift = 'S2';
            }

            $totalPlanQty += $plan->total_target;
            $totalDandory += ($plan->dandory_time ?? 15);

            $dandoryH = ($plan->dandory_time ?? 15) / 60;
            $duration = ($plan->cap_per_hour > 0 && $plan->total_target > 0)
                ? ($plan->total_target / $plan->cap_per_hour) + $dandoryH
                : 0;
            $totalWorkingHours += $duration;

            $defaultStart = ($t_s1 > 0) ? "07:30" : "19:30";
            $startTime = $lineFinishTime[$plan->line_code] ?? $defaultStart;
            $plan->start_time = $startTime;
            $plan->ahir_time = date('H:i', strtotime($startTime . " + " . round($duration * 60) . " minutes"));
            $lineFinishTime[$plan->line_code] = $plan->ahir_time;
        }

        $availableLines = DB::table('line_welding')->get();

        $bomParents = Schema::hasTable('part_boms')
            ? DB::table('part_boms')->distinct()->pluck('parent_part_no')->toArray()
            : [];

        $bomWipComponents = Schema::hasTable('part_boms')
            ? DB::table('part_boms')->where('source_type', 'WIP')->distinct()->pluck('component_code')->toArray()
            : [];

        $availableParts = DB::table('parts')
            ->where(function ($q) use ($bomWipComponents) {
                $q->where('next_process', 'WELDING')
                  ->whereNotIn('part_no', $bomWipComponents);
            })
            ->orWhereIn('part_no', $bomParents)
            ->orderBy('part_no', 'asc')
            ->get();

        return view('PPIC.welding_mps', compact(
            'plans', 'date', 'availableLines', 'availableParts',
            'totalPlanQty', 'totalWorkingHours', 'totalDandory'
        ))->with('shift', $shiftParam);
    }
    
    /**
     * 10. STORE MPS WELDING (MENDUKUNG BOM WIP & RM + LOG OUT RM + FALLBACK 1:1)
     */
    public function weldingMpsStore(Request $request)
    {
        DB::beginTransaction();
        try {
            $target_s1 = ($request->s1_plan_reg ?? 0) + ($request->s1_plan_ot ?? 0);
            $target_s2 = ($request->s2_plan_reg ?? 0) + ($request->s2_plan_ot ?? 0);
            $total_target = $target_s1 + $target_s2;

            if ($total_target <= 0) {
                throw new \Exception("Target produksi Welding tidak boleh kosong / 0.");
            }

            $cleanPart = trim(urldecode($request->part_no));
            if (strpos($cleanPart, ' - ') !== false) {
                $cleanPart = trim(explode(' - ', $cleanPart)[0]);
            }

            $partData = DB::table('parts')->where('part_no', $cleanPart)->first();
            $actualCustomerCode = $partData ? $partData->customer_code : ($request->customer_code ?? 'SAI');

            $logTimestamp = date('Y-m-d H:i:s', strtotime($request->plan_date . ' ' . date('H:i:s')));
            $noProdRef = 'WOS-WELD-' . date('YmdHis');

            $boms = Schema::hasTable('part_boms')
                ? DB::table('part_boms')->where('parent_part_no', $cleanPart)->get()
                : collect();

            if ($boms->isEmpty()) {
                $fg = DB::table('finished_goods')->where('part_no', $cleanPart)->first();
                $wipStock = $fg ? (int)$fg->welding_stock : 0;

                if ($wipStock < $total_target) {
                    throw new \Exception("❌ PLAN DITOLAK: STOK WIP KURANG! Butuh {$total_target} Pcs, Tersedia {$wipStock} Pcs.");
                }

                DB::table('finished_goods')->where('part_no', $cleanPart)->decrement('welding_stock', $total_target);
            } else {
                // Jika BOM hanya berisi RM tanpa komponen WIP, validasi stok WIP part induknya sendiri
                if ($boms->where('source_type', 'WIP')->isEmpty()) {
                    $availInduk = (int)(DB::table('finished_goods')->where('part_no', $cleanPart)->value('welding_stock') ?? 0);
                    if ($availInduk < $total_target) {
                        throw new \Exception("❌ STOK WIP [{$cleanPart}] KURANG! Butuh {$total_target} Pcs, Tersedia {$availInduk} Pcs.");
                    }
                }

                foreach ($boms as $bom) {
                    $needQty = $total_target * (int)$bom->qty_per_unit;

                    if ($bom->source_type === 'WIP') {
                        $fgComp = DB::table('finished_goods')->where('part_no', $bom->component_code)->first();
                        $avail = $fgComp ? (int)$fgComp->welding_stock : 0;
                        if ($avail < $needQty) {
                            throw new \Exception("❌ STOK WIP KOMPONEN [{$bom->component_code}] KURANG! Butuh {$needQty} Pcs, Tersedia {$avail} Pcs.");
                        }
                    } elseif ($bom->source_type === 'RM') {
                        $avail = (int) DB::table('rm_stocks')
                            ->where('material_code', $bom->component_code)
                            ->where('stock_pcs', '>', 0)
                            ->sum('stock_pcs');
                        if ($avail < $needQty) {
                            throw new \Exception("❌ STOK RM/NUT [{$bom->component_code}] KURANG! Butuh {$needQty} Pcs, Tersedia {$avail} Pcs.");
                        }
                    }
                }

                // Potong WIP part induk jika BOM hanya berisi RM
                if ($boms->where('source_type', 'WIP')->isEmpty()) {
                    DB::table('finished_goods')->where('part_no', $cleanPart)->decrement('welding_stock', $total_target);
                }

                foreach ($boms as $bom) {
                    $needQty = $total_target * (int)$bom->qty_per_unit;

                    if ($bom->source_type === 'WIP') {
                        DB::table('finished_goods')->where('part_no', $bom->component_code)->decrement('welding_stock', $needQty);
                    } elseif ($bom->source_type === 'RM') {
                        $rmRows = DB::table('rm_stocks')
                            ->where('material_code', $bom->component_code)
                            ->where('stock_pcs', '>', 0)
                            ->orderBy('id', 'asc')
                            ->get();

                        $rem = $needQty;
                        foreach ($rmRows as $rm) {
                            if ($rem <= 0) break;
                            $take = min((int)$rm->stock_pcs, $rem);
                            DB::table('rm_stocks')->where('id', $rm->id)->decrement('stock_pcs', $take);

                            DB::table('rm_production_logs')->insert([
                                'rm_stock_id'   => $rm->id,
                                'material_code' => $bom->component_code,
                                'pcs_used'      => $take,
                                'no_produksi'   => $noProdRef,
                                'created_at'    => $logTimestamp
                            ]);

                            $rem -= $take;
                        }
                    }
                }
            }

            DB::table('welding_plans')->insert([
                'plan_date'     => $request->plan_date,
                'part_no'       => $cleanPart,
                'customer_code' => $actualCustomerCode,
                'line_code'     => $request->line_code,
                'manpower'      => $request->manpower ?? 1,
                'process_qty'   => $request->process_qty ?? 1,
                'qty_lot'       => $request->qty_lot ?? 200,
                'cap_per_hour'  => $request->cap_per_hour ?? 320,
                's1_plan_reg'   => $request->s1_plan_reg ?? 0,
                's1_plan_ot'    => $request->s1_plan_ot ?? 0,
                's2_plan_reg'   => $request->s2_plan_reg ?? 0,
                's2_plan_ot'    => $request->s2_plan_ot ?? 0,
                'dandory_time'  => $request->dandory_time ?? 15,
                'created_at'    => $logTimestamp,
                'updated_at'    => now()
            ]);

            $mesin = DB::table('line_welding')->where('kode_line', $request->line_code)->first();
            $mesin_id = $mesin ? $mesin->id : null;
            $ket = "AUTO-DEPLOY FROM PPIC";

            if ($target_s1 > 0) {
                $base_prod_s1 = 'WOS-WELD-S1-' . date('YmdHis');
                DB::table('welding_batches')->insert([
                    'no_produksi_stamping' => $base_prod_s1,
                    'line_id'       => $mesin_id,
                    'part_no'       => $cleanPart,
                    'shift'         => 'Pagi',
                    'qty_masuk'     => $target_s1,
                    'status'        => 'PROSES',
                    'keterangan'    => $ket,
                    'created_at'    => $logTimestamp,
                    'updated_at'    => now()
                ]);
            }

            if ($target_s2 > 0) {
                $base_prod_s2 = 'WOS-WELD-S2-' . date('YmdHis', strtotime('+1 second'));
                DB::table('welding_batches')->insert([
                    'no_produksi_stamping' => $base_prod_s2,
                    'line_id'       => $mesin_id,
                    'part_no'       => $cleanPart,
                    'shift'         => 'Malam',
                    'qty_masuk'     => $target_s2,
                    'status'        => 'PROSES',
                    'keterangan'    => $ket,
                    'created_at'    => $logTimestamp,
                    'updated_at'    => now()
                ]);
            }

            DB::commit();
            return redirect()->back()->with('success', "✅ Jadwal Welding Berhasil Dideploy ke Terminal! Total {$total_target} Pcs (dan komponen terkait) otomatis dipotong dari Gudang.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * 10B. UPDATE & REVISI WOS WELDING (MENDUKUNG BOM WIP & RM + LOG OUT/RETURN RM + FALLBACK 1:1)
     */
    public function updateWosWelding(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $plan = DB::table('welding_plans')->where('id', $id)->first();
            if (!$plan) throw new \Exception("Schedule Welding tidak ditemukan.");

            $mesinPlan = DB::table('line_welding')->where('kode_line', $plan->line_code)->first();
            $planLineId = $mesinPlan ? $mesinPlan->id : null;

            $old_target_s1 = $plan->s1_plan_reg + $plan->s1_plan_ot;
            $old_target_s2 = $plan->s2_plan_reg + $plan->s2_plan_ot;
            $old_total = $old_target_s1 + $old_target_s2;

            $batchQuery = DB::table('welding_batches')
                ->where('part_no', $plan->part_no)
                ->whereDate('created_at', $plan->plan_date);

            if ($planLineId) {
                $batchQuery->where('line_id', $planLineId);
            }

            if ($old_target_s1 > 0 && $old_target_s2 == 0) {
                $batchQuery->where('shift', 'Pagi');
            } elseif ($old_target_s2 > 0 && $old_target_s1 == 0) {
                $batchQuery->where('shift', 'Malam');
            }

            $existingBatches = $batchQuery->get();

            $isStarted = $existingBatches->contains(function($b) {
                return $b->qty_ok > 0 || $b->qty_ng > 0 || $b->status === 'COMPLETED';
            });

            if ($isStarted) {
                throw new \Exception("❌ REVISI DITOLAK! WOS Welding ini sudah mulai dikerjakan (Aktual > 0) atau sudah ditutup.");
            }

            $new_target_s1 = (int)($request->s1_plan_reg ?? 0) + (int)($request->s1_plan_ot ?? 0);
            $new_target_s2 = (int)($request->s2_plan_reg ?? 0) + (int)($request->s2_plan_ot ?? 0);
            $new_total = $new_target_s1 + $new_target_s2;

            $logTimestamp = date('Y-m-d H:i:s', strtotime($plan->plan_date . ' ' . date('H:i:s')));

            $boms = Schema::hasTable('part_boms')
                ? DB::table('part_boms')->where('parent_part_no', $plan->part_no)->get()
                : collect();

            // 1. JIKA REVISI JADI 0 (BATAL)
            if ($new_total <= 0) {
                if ($boms->isEmpty()) {
                    DB::table('finished_goods')->where('part_no', $plan->part_no)->increment('welding_stock', $old_total);
                } else {
                    if ($boms->where('source_type', 'WIP')->isEmpty()) {
                        DB::table('finished_goods')->where('part_no', $plan->part_no)->increment('welding_stock', $old_total);
                    }

                    foreach ($boms as $bom) {
                        $returnQty = $old_total * (int)$bom->qty_per_unit;
                        if ($bom->source_type === 'WIP') {
                            DB::table('finished_goods')->where('part_no', $bom->component_code)->increment('welding_stock', $returnQty);
                        } else {
                            $rmTarget = DB::table('rm_stocks')->where('material_code', $bom->component_code)->orderBy('id', 'desc')->first();
                            if ($rmTarget) {
                                DB::table('rm_stocks')->where('id', $rmTarget->id)->increment('stock_pcs', $returnQty);
                                DB::table('rm_incoming_logs')->insert([
                                    'rm_stock_id'   => $rmTarget->id,
                                    'material_code' => $bom->component_code,
                                    'pcs_in'        => $returnQty,
                                    'source'        => 'return',
                                    'no_produksi'   => 'REV-WELD-CANCEL-' . date('YmdHis'),
                                    'created_at'    => $logTimestamp
                                ]);
                            }
                        }
                    }
                }

                if ($existingBatches->isNotEmpty()) {
                    DB::table('welding_batches')->whereIn('id', $existingBatches->pluck('id'))->delete();
                }
                DB::table('welding_plans')->where('id', $id)->delete();

                DB::commit();
                return redirect()->back()->with('success', "✅ Jadwal Welding Berhasil Dibatalkan (Target 0). Seluruh stok komponen (WIP/RM) dikembalikan ke Gudang!");
            }

            // 2. JIKA REVISI BERUBAH JUMLAH
            $selisih = $new_total - $old_total;
            if ($selisih != 0) {
                if ($boms->isEmpty()) {
                    if ($selisih > 0) {
                        $fg = DB::table('finished_goods')->where('part_no', $plan->part_no)->first();
                        $wipStock = $fg ? (int)$fg->welding_stock : 0;

                        if ($wipStock < $selisih) {
                            throw new \Exception("❌ REVISI DITOLAK! Sisa stok WIP di gudang hanya {$wipStock} Pcs, tidak cukup untuk menambah {$selisih} Pcs.");
                        }
                        DB::table('finished_goods')->where('part_no', $plan->part_no)->decrement('welding_stock', $selisih);
                    } else {
                        DB::table('finished_goods')->where('part_no', $plan->part_no)->increment('welding_stock', abs($selisih));
                    }
                } else {
                    if ($boms->where('source_type', 'WIP')->isEmpty()) {
                        if ($selisih > 0) {
                            $availInduk = (int)(DB::table('finished_goods')->where('part_no', $plan->part_no)->value('welding_stock') ?? 0);
                            if ($availInduk < $selisih) {
                                throw new \Exception("❌ REVISI DITOLAK! WIP [{$plan->part_no}] kurang. Butuh +{$selisih} Pcs, Sisa {$availInduk} Pcs.");
                            }
                            DB::table('finished_goods')->where('part_no', $plan->part_no)->decrement('welding_stock', $selisih);
                        } else {
                            DB::table('finished_goods')->where('part_no', $plan->part_no)->increment('welding_stock', abs($selisih));
                        }
                    }

                    foreach ($boms as $bom) {
                        $diffQty = abs($selisih) * (int)$bom->qty_per_unit;
                        if ($selisih > 0) {
                            if ($bom->source_type === 'WIP') {
                                $avail = (int)(DB::table('finished_goods')->where('part_no', $bom->component_code)->value('welding_stock') ?? 0);
                                if ($avail < $diffQty) {
                                    throw new \Exception("❌ REVISI DITOLAK! WIP [{$bom->component_code}] kurang. Butuh +{$diffQty} Pcs, Sisa {$avail} Pcs.");
                                }
                                DB::table('finished_goods')->where('part_no', $bom->component_code)->decrement('welding_stock', $diffQty);
                            } else {
                                $avail = (int)DB::table('rm_stocks')->where('material_code', $bom->component_code)->where('stock_pcs', '>', 0)->sum('stock_pcs');
                                if ($avail < $diffQty) {
                                    throw new \Exception("❌ REVISI DITOLAK! RM/Nut [{$bom->component_code}] kurang. Butuh +{$diffQty} Pcs, Sisa {$avail} Pcs.");
                                }
                                $rem = $diffQty;
                                $rmRows = DB::table('rm_stocks')->where('material_code', $bom->component_code)->where('stock_pcs', '>', 0)->orderBy('id', 'asc')->get();
                                foreach ($rmRows as $rm) {
                                    if ($rem <= 0) break;
                                    $take = min((int)$rm->stock_pcs, $rem);
                                    DB::table('rm_stocks')->where('id', $rm->id)->decrement('stock_pcs', $take);
                                    DB::table('rm_production_logs')->insert([
                                        'rm_stock_id'   => $rm->id,
                                        'material_code' => $bom->component_code,
                                        'pcs_used'      => $take,
                                        'no_produksi'   => 'REV-WELD-ADD-' . date('YmdHis'),
                                        'created_at'    => $logTimestamp
                                    ]);
                                    $rem -= $take;
                                }
                            }
                        } else {
                            if ($bom->source_type === 'WIP') {
                                DB::table('finished_goods')->where('part_no', $bom->component_code)->increment('welding_stock', $diffQty);
                            } else {
                                $rmTarget = DB::table('rm_stocks')->where('material_code', $bom->component_code)->orderBy('id', 'desc')->first();
                                if ($rmTarget) {
                                    DB::table('rm_stocks')->where('id', $rmTarget->id)->increment('stock_pcs', $diffQty);
                                    DB::table('rm_incoming_logs')->insert([
                                        'rm_stock_id'   => $rmTarget->id,
                                        'material_code' => $bom->component_code,
                                        'pcs_in'        => $diffQty,
                                        'source'        => 'return',
                                        'no_produksi'   => 'REV-WELD-RTN-' . date('YmdHis'),
                                        'created_at'    => $logTimestamp
                                    ]);
                                }
                            }
                        }
                    }
                }
            }

            DB::table('welding_plans')->where('id', $id)->update([
                's1_plan_reg'  => $request->s1_plan_reg ?? 0,
                's1_plan_ot'   => $request->s1_plan_ot ?? 0,
                's2_plan_reg'  => $request->s2_plan_reg ?? 0,
                's2_plan_ot'   => $request->s2_plan_ot ?? 0,
                'cap_per_hour' => $request->cap_per_hour ?? $plan->cap_per_hour,
                'dandory_time' => $request->dandory_time ?? $plan->dandory_time,
                'updated_at'   => now()
            ]);

            $mesin = DB::table('line_welding')->where('kode_line', $request->line_code ?? $plan->line_code)->first();
            $mesin_id = $mesin ? $mesin->id : null;
            $keteranganRev = "DIREVISI PPIC (TGL: ".date('d/m').")";

            $bS1 = $existingBatches->where('shift', 'Pagi')->first();
            if ($new_target_s1 > 0) {
                if ($bS1) {
                    DB::table('welding_batches')->where('id', $bS1->id)->update([
                        'qty_masuk' => $new_target_s1, 'keterangan' => $keteranganRev, 'line_id' => $mesin_id, 'updated_at' => now()
                    ]);
                } else {
                    DB::table('welding_batches')->insert([
                        'no_produksi_stamping' => 'WOS-WELD-S1-REV-' . date('YmdHis'), 'line_id' => $mesin_id, 'part_no' => $plan->part_no, 'shift' => 'Pagi',
                        'qty_masuk' => $new_target_s1, 'status' => 'PROSES', 'keterangan' => $keteranganRev, 'created_at' => $logTimestamp, 'updated_at' => now()
                    ]);
                }
            } else {
                if ($bS1) DB::table('welding_batches')->where('id', $bS1->id)->delete();
            }

            $bS2 = $existingBatches->where('shift', 'Malam')->first();
            if ($new_target_s2 > 0) {
                if ($bS2) {
                    DB::table('welding_batches')->where('id', $bS2->id)->update([
                        'qty_masuk' => $new_target_s2, 'keterangan' => $keteranganRev, 'line_id' => $mesin_id, 'updated_at' => now()
                    ]);
                } else {
                    DB::table('welding_batches')->insert([
                        'no_produksi_stamping' => 'WOS-WELD-S2-REV-' . date('YmdHis'), 'line_id' => $mesin_id, 'part_no' => $plan->part_no, 'shift' => 'Malam',
                        'qty_masuk' => $new_target_s2, 'status' => 'PROSES', 'keterangan' => $keteranganRev, 'created_at' => $logTimestamp, 'updated_at' => now()
                    ]);
                }
            } else {
                if ($bS2) DB::table('welding_batches')->where('id', $bS2->id)->delete();
            }

            DB::commit();
            return redirect()->back()->with('success', "✅ Revisi Welding Sukses! Target diperbarui dan Stok Komponen (WIP/RM) disesuaikan otomatis.");
        } catch (\Exception $e) {
            DB::rollBack(); return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * 11. PRINT WOS WELDING
     */
    public function printWosWelding($date, $line_code)
    {
        $plansS1 = DB::table('welding_plans')
            ->leftJoin('parts', 'welding_plans.part_no', '=', 'parts.part_no')
            ->where('welding_plans.plan_date', $date)
            ->where('welding_plans.line_code', $line_code)
            ->where(DB::raw('welding_plans.s1_plan_reg + welding_plans.s1_plan_ot'), '>', 0)
            ->select('welding_plans.*', 'parts.part_name')
            ->orderBy('welding_plans.id', 'asc')
            ->get();

        $plansS2 = DB::table('welding_plans')
            ->leftJoin('parts', 'welding_plans.part_no', '=', 'parts.part_no')
            ->where('welding_plans.plan_date', $date)
            ->where('welding_plans.line_code', $line_code)
            ->where(DB::raw('welding_plans.s2_plan_reg + welding_plans.s2_plan_ot'), '>', 0)
            ->select('welding_plans.*', 'parts.part_name')
            ->orderBy('welding_plans.id', 'asc')
            ->get();

        if ($plansS1->isEmpty() && $plansS2->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada jadwal Welding di mesin ini untuk dicetak.');
        }

        $parts = collect()->merge($plansS1)->merge($plansS2)->pluck('part_no')->unique()->toArray();
        
        $batches = DB::table('welding_batches')
            ->whereIn('part_no', $parts)
            ->whereDate('created_at', $date)
            ->get();

        foreach ($plansS1 as $p) {
            $batchData = $batches->where('part_no', $p->part_no)->where('shift', 'Pagi')->first();
            
            if ($batchData) {
                $p->no_produksi = $batchData->no_produksi_stamping ?? '-';
                $p->actual_ok   = $batchData->qty_ok ?? 0;
                $p->actual_ng   = $batchData->qty_ng ?? 0;
                $p->actual_ret  = $batchData->qty_return ?? 0;
                $p->actual_start = $batchData->created_at ? date('H:i', strtotime($batchData->created_at)) : '';
                $p->actual_end   = ($batchData->status == 'COMPLETED') ? date('H:i', strtotime($batchData->updated_at)) : '';
            } else {
                $p->no_produksi = '-';
                $p->actual_ok = 0; $p->actual_ng = 0; $p->actual_ret = 0;
                $p->actual_start = ''; $p->actual_end = '';
            }
        }

        foreach ($plansS2 as $p) {
            $batchData = $batches->where('part_no', $p->part_no)->where('shift', 'Malam')->first();
            
            if ($batchData) {
                $p->no_produksi = $batchData->no_produksi_stamping ?? '-';
                $p->actual_ok   = $batchData->qty_ok ?? 0;
                $p->actual_ng   = $batchData->qty_ng ?? 0;
                $p->actual_ret  = $batchData->qty_return ?? 0;
                $p->actual_start = $batchData->created_at ? date('H:i', strtotime($batchData->created_at)) : '';
                $p->actual_end   = ($batchData->status == 'COMPLETED') ? date('H:i', strtotime($batchData->updated_at)) : '';
            } else {
                $p->no_produksi = '-';
                $p->actual_ok = 0; $p->actual_ng = 0; $p->actual_ret = 0;
                $p->actual_start = ''; $p->actual_end = '';
            }
        }

        return view('PPIC.print_wos_welding', compact('plansS1', 'plansS2', 'batches', 'date', 'line_code'));
    }

    /**
     * 12. PRINT SERAH TERIMA WELDING (WIP & BOM KOMPONEN)
     */
    public function printSerahTerimaWelding(Request $request, $date, $line_code)
    {
        $clean_line = trim(urldecode($line_code));
        $shift = $request->shift ?? 'S1'; 

        $plans = DB::table('welding_plans')
            ->where('plan_date', $date)
            ->where('line_code', 'LIKE', "%{$clean_line}%")
            ->get();
            
        if ($plans->isEmpty()) return redirect()->back()->with('error', 'Belum ada Material Request (WIP) untuk mesin ini.');

        $parts = $plans->pluck('part_no')->toArray();

        $batchesRaw = DB::table('welding_batches')
            ->leftJoin('parts', 'welding_batches.part_no', '=', 'parts.part_no')
            ->whereIn('welding_batches.part_no', $parts)
            ->whereDate('welding_batches.created_at', $date)
            ->select('welding_batches.*', 'parts.part_name', 'parts.customer_code as part_cust')
            ->orderBy('welding_batches.id', 'asc')
            ->get();

        $allBatches = collect();

        foreach ($batchesRaw as $batch) {
            $boms = Schema::hasTable('part_boms')
                ? DB::table('part_boms')->where('parent_part_no', $batch->part_no)->get()
                : collect();

            if ($boms->isEmpty()) {
                $item = clone $batch;
                $item->display_part_no   = $batch->part_no;
                $item->display_part_name = $batch->part_name;
                $item->customer_code     = $batch->part_cust ?? 'SAI';
                $item->no_surat_jalan    = 'WIP-STAMPING';
                $item->coil_id = '-'; $item->spec = '-'; $item->size = '-';
                $item->qty_ambil_pcs     = $batch->qty_masuk;
                $allBatches->push($item);
            } else {
                // Jika BOM hanya berisi RM (Nut/Baut) tanpa komponen WIP,
                // otomatis cetak juga part induknya sendiri dari WIP-STAMPING
                if ($boms->where('source_type', 'WIP')->isEmpty()) {
                    $itemWip = clone $batch;
                    $itemWip->display_part_no   = $batch->part_no;
                    $itemWip->display_part_name = $batch->part_name;
                    $itemWip->customer_code     = $batch->part_cust ?? 'SAI';
                    $itemWip->no_surat_jalan    = 'WIP-STAMPING';
                    $itemWip->coil_id = '-'; $itemWip->spec = '-'; $itemWip->size = '-';
                    $itemWip->qty_ambil_pcs     = $batch->qty_masuk;
                    $allBatches->push($itemWip);
                }

                foreach ($boms as $bom) {
                    $item = clone $batch;
                    $item->display_part_no   = $bom->component_code;
                    $item->display_part_name = "COMP FOR: {$batch->part_no} (x{$bom->qty_per_unit})";
                    $item->customer_code     = $batch->part_cust ?? 'SAI';
                    $item->no_surat_jalan    = $bom->source_type === 'WIP' ? 'WIP-STAMPING' : 'RM-WAREHOUSE';
                    $item->coil_id = '-'; $item->spec = '-'; $item->size = '-';
                    $item->qty_ambil_pcs     = $batch->qty_masuk * (int)$bom->qty_per_unit;
                    $allBatches->push($item);
                }
            }
        }

        $batchesS1 = $allBatches->filter(fn($b) => in_array($b->shift, ['Pagi', 'S1', 'Shift 1']))->values();
        $batchesS2 = $allBatches->filter(fn($b) => in_array($b->shift, ['Malam', 'S2', 'Shift 2']))->values();
        $batches = $allBatches;

        return view('PPIC.print_serah_terima_welding', compact('batches', 'batchesS1', 'batchesS2', 'date', 'shift', 'line_code'));
    }

    /**
     * 5C. PRINT WOS KHUSUS SMALL PRESS
     */
    public function printWosSmall($date, $shift, $line_code)
    {
        $plansS1 = DB::table('production_plans')->where('plan_date', $date)->where('line_code', $line_code)->where(DB::raw('s1_plan_reg + s1_plan_ot'), '>', 0)->orderBy('id', 'asc')->get();
        $plansS2 = DB::table('production_plans')->where('plan_date', $date)->where('line_code', $line_code)->where(DB::raw('s2_plan_reg + s2_plan_ot'), '>', 0)->orderBy('id', 'asc')->get();

        if ($plansS1->isEmpty() && $plansS2->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada jadwal Small Press di mesin ini untuk dicetak.');
        }

        $planIds = collect()->merge($plansS1)->merge($plansS2)->pluck('id')->unique()->toArray();
        $batches = DB::table('produksi_batches')
            ->leftJoin('rm_stocks', 'produksi_batches.rm_stock_id', '=', 'rm_stocks.id')
            ->whereIn('produksi_batches.plan_id', $planIds)
            ->select('produksi_batches.*', 'rm_stocks.coil_id', 'rm_stocks.spec', 'rm_stocks.size', 'rm_stocks.material_name')
            ->get();

        $plansS1 = $plansS1->filter(function($plan) use ($batches) {
            $batchData = $batches->where('plan_id', $plan->id)->where('shift', 'Pagi')->first();
            if ($batchData) {
                $plan->no_produksi = $batchData->no_produksi ?? '-';
                $plan->keterangan = $batchData->keterangan;
                $plan->actual_ok = $batchData->qty_hasil_ok ?? 0;
                $plan->actual_ng = $batchData->qty_hasil_ng ?? 0;
                $plan->actual_start = $batchData->created_at ? date('H:i', strtotime($batchData->created_at)) : '';
                $plan->actual_end = ($batchData->status == 'COMPLETED') ? date('H:i', strtotime($batchData->updated_at)) : '';
            } else {
                $plan->no_produksi = '-';
                $plan->actual_ok = 0; $plan->actual_ng = 0; $plan->actual_start = ''; $plan->actual_end = '';
            }
            return true;
        })->values();

        $plansS2 = $plansS2->filter(function($plan) use ($batches) {
            $batchData = $batches->where('plan_id', $plan->id)->where('shift', 'Malam')->first();
            if ($batchData) {
                $plan->no_produksi = $batchData->no_produksi ?? '-';
                $plan->keterangan = $batchData->keterangan;
                $plan->actual_ok = $batchData->qty_hasil_ok ?? 0;
                $plan->actual_ng = $batchData->qty_hasil_ng ?? 0;
                $plan->actual_start = $batchData->created_at ? date('H:i', strtotime($batchData->created_at)) : '';
                $plan->actual_end = ($batchData->status == 'COMPLETED') ? date('H:i', strtotime($batchData->updated_at)) : '';
            } else {
                $plan->no_produksi = '-';
                $plan->actual_ok = 0; $plan->actual_ng = 0; $plan->actual_start = ''; $plan->actual_end = '';
            }
            return true;
        })->values();

        return view('PPIC.print_wos_small', compact('plansS1', 'plansS2', 'batches', 'date', 'line_code'));
    }

    /**
     * 6B. PRINT SURAT SERAH TERIMA MATERIAL (BPRM) KHUSUS SMALL PRESS
     */
    public function printSerahTerimaSmall($date, $shift, $line_code)
    {
        $planIds = DB::table('production_plans')->where('plan_date', $date)->where('line_code', $line_code)->pluck('id');

        $batchesRaw = DB::table('produksi_batches')
            ->leftJoin('parts', 'produksi_batches.material_code', '=', 'parts.part_no')
            ->whereIn('produksi_batches.plan_id', $planIds)
            ->where('produksi_batches.no_produksi', 'NOT LIKE', '%-S')
            ->select('produksi_batches.*', 'parts.part_name', 'parts.customer_code as part_cust')
            ->orderBy('produksi_batches.id', 'asc')
            ->get();

        if ($batchesRaw->isEmpty()) {
            return redirect()->back()->with('error', 'Belum ada Material Request untuk mesin Small Press ini.');
        }

        $allBatches = collect();

        foreach ($batchesRaw as $batch) {
            $subPartNo = null;
            $subPartName = null;

            $bNoProd = $batch->no_produksi ?? '';
            $bKet = $batch->keterangan ?? '';

            if (str_ends_with($bNoProd, '-M')) {
                $timePrefix = substr($bNoProd, 0, strrpos($bNoProd, '-'));
                $subBatch = DB::table('produksi_batches')->where('no_produksi', $timePrefix . '-S')->first();
                if ($subBatch) {
                    $subPartNo = $subBatch->material_code;
                    $subPartName = DB::table('parts')->where('part_no', $subPartNo)->value('part_name');
                }
            } elseif (strpos($bKet, 'PAIR_MAIN:') === 0) {
                $subPartNo = str_replace('PAIR_MAIN:', '', $bKet);
                $subPartName = DB::table('parts')->where('part_no', $subPartNo)->value('part_name');
            }

            $displayPartNo = $subPartNo ? "{$batch->material_code} / {$subPartNo}" : $batch->material_code;
            $displayPartName = $subPartName ? ($batch->part_name . " / " . $subPartName) : ($batch->part_name ?? $batch->material_code);

            $coilsUsed = DB::table('rm_production_logs')
                ->leftJoin('rm_stocks', 'rm_production_logs.rm_stock_id', '=', 'rm_stocks.id')
                ->where('rm_production_logs.no_produksi', $bNoProd)
                ->select(
                    DB::raw('GROUP_CONCAT(DISTINCT rm_stocks.coil_id SEPARATOR ", ") as coil_id'),
                    DB::raw('MAX(rm_stocks.spec) as spec'),
                    DB::raw('MAX(rm_stocks.size) as size'),
                    DB::raw('MAX(rm_stocks.material_name) as material_name'),
                    DB::raw('MAX(rm_stocks.customer) as stock_cust'),
                    DB::raw('GROUP_CONCAT(DISTINCT rm_stocks.no_surat_jalan SEPARATOR ", ") as stock_sj'),
                    DB::raw('SUM(rm_production_logs.pcs_used) as total_used')
                )
                ->groupBy('rm_production_logs.no_produksi')
                ->first();

            if ($coilsUsed && $coilsUsed->total_used > 0) {
                $item = clone $batch;
                $item->qty_ambil_pcs = $coilsUsed->total_used;
                $item->coil_id = $coilsUsed->coil_id;
                $item->spec = $coilsUsed->spec;
                $item->size = $coilsUsed->size;
                $item->material_name = $coilsUsed->material_name;
                $item->customer_code = $batch->part_cust ?? $coilsUsed->stock_cust ?? 'SAI';
                $item->display_part_no = $displayPartNo;
                $item->display_part_name = $displayPartName;

                if (!empty($coilsUsed->stock_sj) && $coilsUsed->stock_sj !== '-') {
                    $item->no_surat_jalan = $coilsUsed->stock_sj;
                } else {
                    $incomingSj = DB::table('rm_incoming_logs')->where('rm_stock_id', $coilsUsed->rm_stock_id ?? 0)->where('source', 'supplier')->orderBy('id', 'desc')->value('no_produksi');
                    $item->no_surat_jalan = $incomingSj ?? '-';
                }
                $allBatches->push($item);
            } else {
                $stockData = DB::table('rm_stocks')->where('id', $batch->rm_stock_id)->first();
                $item = clone $batch;
                $item->coil_id = $stockData->coil_id ?? '-';
                $item->spec = $stockData->spec ?? '-';
                $item->size = $stockData->size ?? '-';
                $item->customer_code = $batch->part_cust ?? $stockData->customer ?? 'SAI';
                $item->display_part_no = $displayPartNo;
                $item->display_part_name = $displayPartName;
                $item->no_surat_jalan = $stockData->no_surat_jalan ?? '-';
                $allBatches->push($item);
            }
        }

        $batchesS1 = $allBatches->filter(fn($b) => in_array($b->shift, ['Pagi', 'S1', 'Shift 1']))->values();
        $batchesS2 = $allBatches->filter(fn($b) => in_array($b->shift, ['Malam', 'S2', 'Shift 2']))->values();
        $batches = $allBatches;

        return view('PPIC.print_serahterima_small', compact('batches', 'batchesS1', 'batchesS2', 'date', 'shift', 'line_code'));
    }
    
    /**
     * AJAX REALTIME STOCK CHECKER (UNTUK VALIDASI MODAL REGISTER PLAN)
     */
   public function checkRmStockAjax(Request $request, $part_no = null)
    {
        try {
            $rawPart = $part_no ?? $request->part_no ?? $request->part;
            $cleanPart = trim(urldecode($rawPart));

            if (strpos($cleanPart, ' - ') !== false) {
                $cleanPart = trim(explode(' - ', $cleanPart)[0]);
            }

            $availableCoils = DB::table('rm_stocks')
                ->where(function ($q) use ($cleanPart) {
                    $q->where('material_code', $cleanPart)
                      ->orWhere('material_name', $cleanPart)
                      ->orWhereRaw("REPLACE(material_code, ' ', '') = ?", [str_replace(' ', '', $cleanPart)]);
                })
                ->where('stock_pcs', '>', 0)
                ->orderBy('id', 'asc')
                ->get()
                ->unique('coil_id');

            $cavity = 1;

            if ($availableCoils->isNotEmpty()) {
                $firstCoil = $availableCoils->first();
                $cavity = ($firstCoil && $firstCoil->cavity > 0) ? (int) $firstCoil->cavity : 1;
            } else {
                $refStock = DB::table('rm_stocks')
                    ->where(function ($q) use ($cleanPart) {
                        $q->where('material_code', $cleanPart)
                          ->orWhere('material_name', $cleanPart)
                          ->orWhereRaw("REPLACE(material_code, ' ', '') = ?", [str_replace(' ', '', $cleanPart)]);
                    })
                    ->first();

                if ($refStock) {
                    $cavity = ($refStock->cavity > 0) ? (int) $refStock->cavity : 1;

                    $availableCoils = DB::table('rm_stocks')
                        ->where('customer', trim($refStock->customer))
                        ->where(DB::raw('TRIM(spec)'), trim($refStock->spec))
                        ->where(DB::raw("REPLACE(size, ' ', '')"), str_replace(' ', '', $refStock->size))
                        ->where('stock_pcs', '>', 0)
                        ->orderBy('id', 'asc')
                        ->get()
                        ->unique('coil_id');
                }
            }

            $totalStock = (int) $availableCoils->sum('stock_pcs');

            return response()->json([
                'status'      => 'success',
                'total_stock' => $totalStock,
                'cavity'      => $cavity
            ]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
    
    /**
     * AJAX REALTIME STOCK CHECKER (UNTUK VALIDASI MODAL REGISTER WELDING PLAN - MENDUKUNG RINCIAN BOM)
     */
  /**
     * AJAX REALTIME STOCK CHECKER (UNTUK VALIDASI MODAL REGISTER WELDING PLAN - MENDUKUNG RINCIAN BOM + AUTO WIP INDUK)
     */
    public function checkWipStockAjax(Request $request, $part_no = null)
    {
        try {
            $rawPart = $part_no ?? $request->part_no ?? $request->part;
            $cleanPart = trim(urldecode($rawPart));
            
            if (strpos($cleanPart, ' - ') !== false) {
                $cleanPart = trim(explode(' - ', $cleanPart)[0]);
            }

            $partData = DB::table('parts')->where('part_no', $cleanPart)->first();
            $customerCode = $partData ? $partData->customer_code : 'AUTO DETECT';

            $boms = Schema::hasTable('part_boms')
                ? DB::table('part_boms')->where('parent_part_no', $cleanPart)->get()
                : collect();

            // Helper: jika part berakhiran -A4 dan stok WIP-nya 0, otomatis cek part regulernya (tanpa -A4)
            $wipPartCode = $cleanPart;
            $availWipInduk = (int)(DB::table('finished_goods')->where('part_no', $cleanPart)->value('welding_stock') ?? 0);
            if ($availWipInduk === 0 && str_ends_with(strtoupper($cleanPart), '-A4')) {
                $basePart = preg_replace('/-A4$/i', '', $cleanPart);
                $availBase = (int)(DB::table('finished_goods')->where('part_no', $basePart)->value('welding_stock') ?? 0);
                if ($availBase > 0) {
                    $wipPartCode = $basePart;
                    $availWipInduk = $availBase;
                }
            }

            $bomDetails = [];

            if ($boms->isEmpty()) {
                $wipStock = $availWipInduk;
            } else {
                $maxBuildable = null;

                if ($boms->where('source_type', 'WIP')->isEmpty()) {
                    $wipPartName = DB::table('parts')->where('part_no', $wipPartCode)->value('part_name') ?? ($partData->part_name ?? '-');
                    $bomDetails[] = [
                        'component_code'  => $wipPartCode,
                        'component_name'  => $wipPartName,
                        'source_type'     => 'WIP',
                        'qty_per_unit'    => 1,
                        'available_stock' => $availWipInduk,
                    ];
                    $maxBuildable = $availWipInduk;
                }

                foreach ($boms as $bom) {
                    $qtyPerUnit = max(1, (int)$bom->qty_per_unit);
                    if ($bom->source_type === 'WIP') {
                        $avail = (int)(DB::table('finished_goods')->where('part_no', $bom->component_code)->value('welding_stock') ?? 0);
                        $compName = DB::table('parts')->where('part_no', $bom->component_code)->value('part_name') ?? '-';
                    } else {
                        $avail = (int)DB::table('rm_stocks')->where('material_code', $bom->component_code)->where('stock_pcs', '>', 0)->sum('stock_pcs');
                        $compName = DB::table('rm_stocks')->where('material_code', $bom->component_code)->value('material_name') ?? '-';
                    }

                    $bomDetails[] = [
                        'component_code'  => $bom->component_code,
                        'component_name'  => $compName,
                        'source_type'     => $bom->source_type,
                        'qty_per_unit'    => $qtyPerUnit,
                        'available_stock' => $avail,
                    ];

                    $possible = (int) floor($avail / $qtyPerUnit);
                    $maxBuildable = is_null($maxBuildable) ? $possible : min($maxBuildable, $possible);
                }
                $wipStock = $maxBuildable ?? 0;
            }

            return response()->json([
                'status'        => 'success',
                'wip_stock'     => $wipStock,
                'customer_code' => $customerCode,
                'is_bom'        => $boms->isNotEmpty(),
                'bom_details'   => $bomDetails
            ]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
    /**
     * =======================================================
     * 13. INVENTORY TRACEABILITY HUB
     * =======================================================
     */
    public function inventoryTrace(Request $request)
    {
        $search = $request->search;
        $selectedCustomer = $request->customer; 
        $selectedPart = $request->part_no; 
        
        $query = DB::table('parts')
            ->leftJoin('finished_goods', 'parts.part_no', '=', 'finished_goods.part_no')
            ->select('parts.part_no', 'parts.part_name', 'parts.customer_code', 'parts.next_process', 'finished_goods.actual_stock as fg_stock', 'finished_goods.welding_stock as wip_stock');
            
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('parts.part_no', 'LIKE', "%{$search}%")->orWhere('parts.part_name', 'LIKE', "%{$search}%");
            });
        }
        if ($selectedCustomer) {
            $query->where('parts.customer_code', $selectedCustomer);
        }
        if ($selectedPart) {
            $query->where('parts.part_no', $selectedPart);
        }
        
        $parts = $query->orderBy('parts.part_no', 'asc')->get();
        $customersList = DB::table('parts')->distinct()->pluck('customer_code');
        
        $partsListQuery = DB::table('parts')->select('part_no', 'part_name')->orderBy('part_no', 'asc');
        if ($selectedCustomer) {
            $partsListQuery->where('customer_code', $selectedCustomer);
        }
        $partsList = $partsListQuery->get();

        $partMaterials = DB::table('master_materials')->get()->groupBy('part_no');
        $allRmStocksRaw = DB::table('rm_stocks')->get();
        
        $rmIncAgg = DB::table('rm_incoming_logs')->select('rm_stock_id', 'source', DB::raw('SUM(pcs_in) as total'))->groupBy('rm_stock_id', 'source')->get();
        $rmOutAgg = DB::table('rm_production_logs')->select('rm_stock_id', DB::raw('SUM(pcs_used) as total'))->groupBy('rm_stock_id')->pluck('total', 'rm_stock_id');
        $prodAct = DB::table('production_actuals')->select('part_no', DB::raw('SUM(qty_ok) as total'))->groupBy('part_no')->pluck('total', 'part_no');
        $wipMapped = $this->getWipOutMapped(true);
        $weldBatches = $wipMapped['totals'];
        $weldAct = DB::table('welding_actuals')->select('part_no', DB::raw('SUM(qty_ok) as total'))->groupBy('part_no')->pluck('total', 'part_no');
        $delvOut = DB::table('deliveries')->select('part_no', DB::raw('SUM(qty_delivery) as total'))->groupBy('part_no')->pluck('total', 'part_no');

        $partNos = $parts->pluck('part_no')->toArray();
        $allProdAct = DB::table('production_actuals')->orderBy('id', 'desc')->take(2000)->get();
        $allWeldAct = DB::table('welding_actuals')->orderBy('id', 'desc')->take(2000)->get();
        $allDelv = DB::table('deliveries')->orderBy('id', 'desc')->take(2000)->get();
        $allWeldBatches = $wipMapped['history'];
        
        $allRmIn = DB::table('rm_incoming_logs')
            ->leftJoin('rm_stocks', 'rm_incoming_logs.rm_stock_id', '=', 'rm_stocks.id')
            ->select('rm_incoming_logs.*', 'rm_stocks.coil_id as stock_coil_id', 'rm_stocks.material_code as stock_mat_code')
            ->orderBy('rm_incoming_logs.id', 'desc')->take(3000)->get();

        $allRmOut = DB::table('rm_production_logs')
            ->leftJoin('rm_stocks', 'rm_production_logs.rm_stock_id', '=', 'rm_stocks.id')
            ->select('rm_production_logs.*', 'rm_stocks.coil_id as stock_coil_id', 'rm_stocks.material_code as stock_mat_code')
            ->orderBy('rm_production_logs.id', 'desc')->take(3000)->get();

        foreach ($parts as $p) {
            $cleanPart = $p->part_no;
            
            $mappedCoils = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                $code = trim($st->material_code);
                $name = trim($st->material_name);
                $clean = str_replace(' ', '', $cleanPart);
                return ($code === $cleanPart || $name === $cleanPart || str_replace(' ', '', $code) === $clean);
            })->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();

            if ($mappedCoils->isEmpty() && isset($partMaterials[$cleanPart])) {
                $relatedMatCodes = $partMaterials[$cleanPart]->pluck('material_code')->toArray();
                $mappedCoils = $allRmStocksRaw->whereIn('material_code', $relatedMatCodes)
                    ->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();
            }

            if ($mappedCoils->isNotEmpty()) {
                $familyStocks = $allRmStocksRaw->whereIn('coil_id', $mappedCoils);
            } else {
                $familyStocks = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                    return trim($st->material_code) === $cleanPart || trim($st->material_name) === $cleanPart;
                });
            }
            
            $myOwnStocks = $familyStocks->filter(function($st) use ($cleanPart, $partMaterials) {
                $related = [$cleanPart];
                if(isset($partMaterials[$cleanPart])) {
                    $related = array_merge($related, $partMaterials[$cleanPart]->pluck('material_code')->toArray());
                }
                return in_array(trim($st->material_code), $related);
            });
            $p->rm_stock = $myOwnStocks->sum('stock_pcs'); 
            
            $familyStockIds = $familyStocks->pluck('id')->toArray(); 

            if (!empty($familyStockIds)) {
                $p->rm_in = $rmIncAgg->whereIn('rm_stock_id', $familyStockIds)->where('source', 'supplier')->sum('total');
                $p->rm_ret = $rmIncAgg->whereIn('rm_stock_id', $familyStockIds)->where('source', 'return')->sum('total');
                
                $outSum = 0;
                foreach($myOwnStocks->pluck('id')->toArray() as $myFid) {
                    $outSum += $rmOutAgg[$myFid] ?? 0;
                }
                $p->rm_out = $outSum;
                
                $myRmIn = $allRmIn->whereIn('rm_stock_id', $familyStockIds)->map(function($item) { $item->type_log = 'IN'; return $item; });
                $myRmOut = $allRmOut->whereIn('rm_stock_id', $familyStockIds)->map(function($item) { $item->type_log = 'OUT'; return $item; });
                $p->history_rm = $myRmIn->concat($myRmOut)->sortByDesc('created_at')->take(15)->values();
            } else {
                $p->rm_in = 0; $p->rm_ret = 0; $p->rm_out = 0;
                $p->history_rm = collect();
            }

            $isWelding = ($p->next_process === 'WELDING');
            if($isWelding) {
                $p->wip_in = $prodAct[$p->part_no] ?? 0;
                $p->wip_out = $weldBatches[$p->part_no] ?? 0;
                $p->fg_in = $weldAct[$p->part_no] ?? 0;
                
                $myWipIn = $allProdAct->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'IN'; return $i; });
                $myWipOut = $allWeldBatches->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'OUT'; return $i; });
                $p->history_wip = $myWipIn->concat($myWipOut)->sortByDesc('created_at')->take(15)->values();

                $myFgIn = $allWeldAct->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'IN'; return $i; });
            } else {
                $p->wip_in = 0;
                $p->wip_out = 0;
                $p->fg_in = $prodAct[$p->part_no] ?? 0;
                
                $p->history_wip = collect();
                $myFgIn = $allProdAct->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'IN'; return $i; });
            }
            $p->fg_out = $delvOut[$p->part_no] ?? 0;

            $myDelv = $allDelv->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'OUT'; return $i; });
            $p->history_fg = $myFgIn->concat($myDelv)->sortByDesc('created_at')->take(15)->values();
        }

        return view('PPIC.inventory_trace', compact('parts', 'search', 'customersList', 'selectedCustomer', 'partsList', 'selectedPart'));
    }

    /**
     * 14. PRINT INVENTORY TRACEABILITY HUB
     */
    public function printInventoryTrace(Request $request)
    {
        $search = $request->search;
        $selectedCustomer = $request->customer; 
        $selectedPart = $request->part_no; 
        
        $query = DB::table('parts')
            ->leftJoin('finished_goods', 'parts.part_no', '=', 'finished_goods.part_no')
            ->select('parts.part_no', 'parts.part_name', 'parts.customer_code', 'parts.next_process', 'finished_goods.actual_stock as fg_stock', 'finished_goods.welding_stock as wip_stock');
            
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('parts.part_no', 'LIKE', "%{$search}%")->orWhere('parts.part_name', 'LIKE', "%{$search}%");
            });
        }
        if ($selectedCustomer) {
            $query->where('parts.customer_code', $selectedCustomer);
        }
        if ($selectedPart) {
            $query->where('parts.part_no', $selectedPart);
        }
        
        $parts = $query->orderBy('parts.part_no', 'asc')->get();

        $partMaterials = DB::table('master_materials')->get()->groupBy('part_no');
        $allRmStocksRaw = DB::table('rm_stocks')->get();
        
        $rmIncAgg = DB::table('rm_incoming_logs')->select('rm_stock_id', 'source', DB::raw('SUM(pcs_in) as total'))->groupBy('rm_stock_id', 'source')->get();
        $rmOutAgg = DB::table('rm_production_logs')->select('rm_stock_id', DB::raw('SUM(pcs_used) as total'))->groupBy('rm_stock_id')->pluck('total', 'rm_stock_id');
        $prodAct = DB::table('production_actuals')->select('part_no', DB::raw('SUM(qty_ok) as total'))->groupBy('part_no')->pluck('total', 'part_no');
        $wipMapped = $this->getWipOutMapped(true);
        $weldBatches = $wipMapped['totals'];
        $weldAct = DB::table('welding_actuals')->select('part_no', DB::raw('SUM(qty_ok) as total'))->groupBy('part_no')->pluck('total', 'part_no');
        $delvOut = DB::table('deliveries')->select('part_no', DB::raw('SUM(qty_delivery) as total'))->groupBy('part_no')->pluck('total', 'part_no');

        $partNos = $parts->pluck('part_no')->toArray();
        $allProdAct = DB::table('production_actuals')->orderBy('id', 'desc')->take(2000)->get();
        $allWeldAct = DB::table('welding_actuals')->orderBy('id', 'desc')->take(2000)->get();
        $allDelv = DB::table('deliveries')->orderBy('id', 'desc')->take(2000)->get();
        $allWeldBatches = $wipMapped['history'];
        
        $allRmIn = DB::table('rm_incoming_logs')
            ->leftJoin('rm_stocks', 'rm_incoming_logs.rm_stock_id', '=', 'rm_stocks.id')
            ->select('rm_incoming_logs.*', 'rm_stocks.coil_id as stock_coil_id', 'rm_stocks.material_code as stock_mat_code')
            ->orderBy('rm_incoming_logs.id', 'desc')->take(3000)->get();

        $allRmOut = DB::table('rm_production_logs')
            ->leftJoin('rm_stocks', 'rm_production_logs.rm_stock_id', '=', 'rm_stocks.id')
            ->select('rm_production_logs.*', 'rm_stocks.coil_id as stock_coil_id', 'rm_stocks.material_code as stock_mat_code')
            ->orderBy('rm_production_logs.id', 'desc')->take(3000)->get();

        foreach ($parts as $p) {
            $cleanPart = $p->part_no;
            $mappedCoils = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                $code = trim($st->material_code);
                $name = trim($st->material_name);
                $clean = str_replace(' ', '', $cleanPart);
                return ($code === $cleanPart || $name === $cleanPart || str_replace(' ', '', $code) === $clean);
            })->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();

            if ($mappedCoils->isEmpty() && isset($partMaterials[$cleanPart])) {
                $relatedMatCodes = $partMaterials[$cleanPart]->pluck('material_code')->toArray();
                $mappedCoils = $allRmStocksRaw->whereIn('material_code', $relatedMatCodes)
                    ->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();
            }

            if ($mappedCoils->isNotEmpty()) {
                $familyStocks = $allRmStocksRaw->whereIn('coil_id', $mappedCoils);
            } else {
                $familyStocks = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                    return trim($st->material_code) === $cleanPart || trim($st->material_name) === $cleanPart;
                });
            }
            
            $myOwnStocks = $familyStocks->filter(function($st) use ($cleanPart, $partMaterials) {
                $related = [$cleanPart];
                if(isset($partMaterials[$cleanPart])) {
                    $related = array_merge($related, $partMaterials[$cleanPart]->pluck('material_code')->toArray());
                }
                return in_array(trim($st->material_code), $related);
            });
            $p->rm_stock = $myOwnStocks->sum('stock_pcs'); 
            $familyStockIds = $familyStocks->pluck('id')->toArray(); 

            if (!empty($familyStockIds)) {
                $p->rm_in = $rmIncAgg->whereIn('rm_stock_id', $familyStockIds)->where('source', 'supplier')->sum('total');
                $p->rm_ret = $rmIncAgg->whereIn('rm_stock_id', $familyStockIds)->where('source', 'return')->sum('total');
                $outSum = 0;
                foreach($myOwnStocks->pluck('id')->toArray() as $myFid) { $outSum += $rmOutAgg[$myFid] ?? 0; }
                $p->rm_out = $outSum;
                
                $myRmIn = $allRmIn->whereIn('rm_stock_id', $familyStockIds)->map(function($item) { $item->type_log = 'IN'; return $item; });
                $myRmOut = $allRmOut->whereIn('rm_stock_id', $familyStockIds)->map(function($item) { $item->type_log = 'OUT'; return $item; });
                $p->history_rm = $myRmIn->concat($myRmOut)->sortByDesc('created_at')->take(15)->values();
            } else {
                $p->rm_in = 0; $p->rm_ret = 0; $p->rm_out = 0;
                $p->history_rm = collect();
            }

            $isWelding = ($p->next_process === 'WELDING');
            if($isWelding) {
                $p->wip_in = $prodAct[$p->part_no] ?? 0;
                $p->wip_out = $weldBatches[$p->part_no] ?? 0;
                $p->fg_in = $weldAct[$p->part_no] ?? 0;
                
                $myWipIn = $allProdAct->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'IN'; return $i; });
                $myWipOut = $allWeldBatches->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'OUT'; return $i; });
                $p->history_wip = $myWipIn->concat($myWipOut)->sortByDesc('created_at')->take(15)->values();
                $myFgIn = $allWeldAct->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'IN'; return $i; });
            } else {
                $p->wip_in = 0;
                $p->wip_out = 0;
                $p->fg_in = $prodAct[$p->part_no] ?? 0;
                
                $p->history_wip = collect();
                $myFgIn = $allProdAct->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'IN'; return $i; });
            }
            $p->fg_out = $delvOut[$p->part_no] ?? 0;
            $myDelv = $allDelv->where('part_no', $p->part_no)->map(function($i) { $i->type_log = 'OUT'; return $i; });
            $p->history_fg = $myFgIn->concat($myDelv)->sortByDesc('created_at')->take(15)->values();
        }

        return view('PPIC.print_inventory_trace', compact('parts', 'search', 'selectedCustomer', 'selectedPart'));
    }

    /**
     * 15. PRINT INVENTORY TRACEABILITY (SUMMARY ONLY)
     */
    public function printInventorySummary(Request $request)
    {
        $search = $request->search;
        $selectedCustomer = $request->customer; 
        $selectedPart = $request->part_no; 
        
        $query = DB::table('parts')
            ->leftJoin('finished_goods', 'parts.part_no', '=', 'finished_goods.part_no')
            ->select('parts.part_no', 'parts.part_name', 'parts.customer_code', 'parts.next_process', 'finished_goods.actual_stock as fg_stock', 'finished_goods.welding_stock as wip_stock');
            
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('parts.part_no', 'LIKE', "%{$search}%")->orWhere('parts.part_name', 'LIKE', "%{$search}%");
            });
        }
        if ($selectedCustomer) {
            $query->where('parts.customer_code', $selectedCustomer);
        }
        if ($selectedPart) {
            $query->where('parts.part_no', $selectedPart);
        }
        
        $parts = $query->orderBy('parts.part_no', 'asc')->get();

        $partMaterials = DB::table('master_materials')->get()->groupBy('part_no');
        $allRmStocksRaw = DB::table('rm_stocks')->get();
        
        $rmIncAgg = DB::table('rm_incoming_logs')->select('rm_stock_id', 'source', DB::raw('SUM(pcs_in) as total'))->groupBy('rm_stock_id', 'source')->get();
        $rmOutAgg = DB::table('rm_production_logs')->select('rm_stock_id', DB::raw('SUM(pcs_used) as total'))->groupBy('rm_stock_id')->pluck('total', 'rm_stock_id');
        $prodAct = DB::table('production_actuals')->select('part_no', DB::raw('SUM(qty_ok) as total'))->groupBy('part_no')->pluck('total', 'part_no');
        $wipMapped = $this->getWipOutMapped(false);
        $weldBatches = $wipMapped['totals'];
        $weldAct = DB::table('welding_actuals')->select('part_no', DB::raw('SUM(qty_ok) as total'))->groupBy('part_no')->pluck('total', 'part_no');
        $delvOut = DB::table('deliveries')->select('part_no', DB::raw('SUM(qty_delivery) as total'))->groupBy('part_no')->pluck('total', 'part_no');

        foreach ($parts as $p) {
            $cleanPart = $p->part_no;
            
            $mappedCoils = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                $code = trim($st->material_code);
                $name = trim($st->material_name);
                $clean = str_replace(' ', '', $cleanPart);
                return ($code === $cleanPart || $name === $cleanPart || str_replace(' ', '', $code) === $clean);
            })->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();

            if ($mappedCoils->isEmpty() && isset($partMaterials[$cleanPart])) {
                $relatedMatCodes = $partMaterials[$cleanPart]->pluck('material_code')->toArray();
                $mappedCoils = $allRmStocksRaw->whereIn('material_code', $relatedMatCodes)
                    ->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();
            }

            if ($mappedCoils->isNotEmpty()) {
                $familyStocks = $allRmStocksRaw->whereIn('coil_id', $mappedCoils);
            } else {
                $familyStocks = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                    return trim($st->material_code) === $cleanPart || trim($st->material_name) === $cleanPart;
                });
            }
            
            $myOwnStocks = $familyStocks->filter(function($st) use ($cleanPart, $partMaterials) {
                $related = [$cleanPart];
                if(isset($partMaterials[$cleanPart])) {
                    $related = array_merge($related, $partMaterials[$cleanPart]->pluck('material_code')->toArray());
                }
                return in_array(trim($st->material_code), $related);
            });
            $p->rm_stock = $myOwnStocks->sum('stock_pcs'); 
            
            $familyStockIds = $familyStocks->pluck('id')->toArray(); 

            if (!empty($familyStockIds)) {
                $p->rm_in = $rmIncAgg->whereIn('rm_stock_id', $familyStockIds)->where('source', 'supplier')->sum('total');
                $p->rm_ret = $rmIncAgg->whereIn('rm_stock_id', $familyStockIds)->where('source', 'return')->sum('total');
                
                $outSum = 0;
                foreach($myOwnStocks->pluck('id')->toArray() as $myFid) {
                    $outSum += $rmOutAgg[$myFid] ?? 0;
                }
                $p->rm_out = $outSum;
            } else {
                $p->rm_in = 0; $p->rm_ret = 0; $p->rm_out = 0;
            }

            $isWelding = ($p->next_process === 'WELDING');
            if($isWelding) {
                $p->wip_in = $prodAct[$p->part_no] ?? 0;
                $p->wip_out = $weldBatches[$p->part_no] ?? 0;
                $p->fg_in = $weldAct[$p->part_no] ?? 0;
            } else {
                $p->wip_in = 0;
                $p->wip_out = 0;
                $p->fg_in = $prodAct[$p->part_no] ?? 0;
            }
            $p->fg_out = $delvOut[$p->part_no] ?? 0;
        }

        return view('PPIC.print_inventory_summary', compact('parts', 'search', 'selectedCustomer', 'selectedPart'));
    }

    /**
     * =======================================================
     * 16. STOCK OPNAME (STO) HUB
     * =======================================================
     */
    public function stockOpname(Request $request)
    {
        $search = $request->search;
        $selectedCustomer = $request->customer; 
        
        $query = DB::table('parts')
            ->leftJoin('finished_goods', 'parts.part_no', '=', 'finished_goods.part_no')
            ->select('parts.part_no', 'parts.part_name', 'parts.customer_code', 'finished_goods.actual_stock as fg_stock', 'finished_goods.welding_stock as wip_stock');
            
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('parts.part_no', 'LIKE', "%{$search}%")->orWhere('parts.part_name', 'LIKE', "%{$search}%");
            });
        }
        if ($selectedCustomer) {
            $query->where('parts.customer_code', $selectedCustomer);
        }
        
        $parts = $query->orderBy('parts.part_no', 'asc')->get();
        $customersList = DB::table('parts')->distinct()->pluck('customer_code');

        $partMaterials = DB::table('master_materials')->get()->groupBy('part_no');
        $allRmStocksRaw = DB::table('rm_stocks')->get();

        foreach ($parts as $p) {
            $cleanPart = $p->part_no;
            
            $mappedCoils = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                $code = trim($st->material_code);
                $name = trim($st->material_name);
                $clean = str_replace(' ', '', $cleanPart);
                return ($code === $cleanPart || $name === $cleanPart || str_replace(' ', '', $code) === $clean);
            })->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();

            if ($mappedCoils->isEmpty() && isset($partMaterials[$cleanPart])) {
                $relatedMatCodes = $partMaterials[$cleanPart]->pluck('material_code')->toArray();
                $mappedCoils = $allRmStocksRaw->whereIn('material_code', $relatedMatCodes)
                    ->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();
            }

            if ($mappedCoils->isNotEmpty()) {
                $familyStocks = $allRmStocksRaw->whereIn('coil_id', $mappedCoils);
            } else {
                $familyStocks = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                    return trim($st->material_code) === $cleanPart || trim($st->material_name) === $cleanPart;
                });
            }
            
            $myOwnStocks = $familyStocks->filter(function($st) use ($cleanPart, $partMaterials) {
                $related = [$cleanPart];
                if(isset($partMaterials[$cleanPart])) {
                    $related = array_merge($related, $partMaterials[$cleanPart]->pluck('material_code')->toArray());
                }
                return in_array(trim($st->material_code), $related);
            });
            
            $p->rm_stock = $myOwnStocks->sum('stock_pcs'); 
        }

        $historySto = [];
        if (Schema::hasTable('sto_logs')) {
            $historySto = DB::table('sto_logs')->orderBy('created_at', 'desc')->get();
        }

        return view('PPIC.sto_index', compact('parts', 'search', 'customersList', 'selectedCustomer', 'historySto'));
    }

    /**
     * 17. PRINT STO (STOCK OPNAME)
     */
    public function printSto(Request $request)
    {
        $search = $request->search;
        $selectedCustomer = $request->customer; 
        
        $query = DB::table('parts')
            ->leftJoin('finished_goods', 'parts.part_no', '=', 'finished_goods.part_no')
            ->select('parts.part_no', 'parts.part_name', 'parts.customer_code', 'finished_goods.actual_stock as fg_stock', 'finished_goods.welding_stock as wip_stock');
            
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('parts.part_no', 'LIKE', "%{$search}%")->orWhere('parts.part_name', 'LIKE', "%{$search}%");
            });
        }
        if ($selectedCustomer) {
            $query->where('parts.customer_code', $selectedCustomer);
        }
        
        $parts = $query->orderBy('parts.part_no', 'asc')->get();

        $partMaterials = DB::table('master_materials')->get()->groupBy('part_no');
        $allRmStocksRaw = DB::table('rm_stocks')->get();

        foreach ($parts as $p) {
            $cleanPart = $p->part_no;
            
            $mappedCoils = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                $code = trim($st->material_code);
                $name = trim($st->material_name);
                $clean = str_replace(' ', '', $cleanPart);
                return ($code === $cleanPart || $name === $cleanPart || str_replace(' ', '', $code) === $clean);
            })->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();

            if ($mappedCoils->isEmpty() && isset($partMaterials[$cleanPart])) {
                $relatedMatCodes = $partMaterials[$cleanPart]->pluck('material_code')->toArray();
                $mappedCoils = $allRmStocksRaw->whereIn('material_code', $relatedMatCodes)
                    ->pluck('coil_id')->map(function($c){ return trim($c); })->filter(function($c){ return $c !== '-' && $c !== ''; })->unique();
            }

            if ($mappedCoils->isNotEmpty()) {
                $familyStocks = $allRmStocksRaw->whereIn('coil_id', $mappedCoils);
            } else {
                $familyStocks = $allRmStocksRaw->filter(function($st) use ($cleanPart) {
                    return trim($st->material_code) === $cleanPart || trim($st->material_name) === $cleanPart;
                });
            }
            
            $myOwnStocks = $familyStocks->filter(function($st) use ($cleanPart, $partMaterials) {
                $related = [$cleanPart];
                if(isset($partMaterials[$cleanPart])) {
                    $related = array_merge($related, $partMaterials[$cleanPart]->pluck('material_code')->toArray());
                }
                return in_array(trim($st->material_code), $related);
            });
            
            $p->rm_stock = $myOwnStocks->sum('stock_pcs'); 
        }
        
        $historySto = [];
        if (Schema::hasTable('sto_logs')) {
            $historySto = DB::table('sto_logs')->orderBy('created_at', 'desc')->get();
        }

        return view('PPIC.print_sto', compact('parts', 'search', 'selectedCustomer', 'historySto'));
    }

    /**
     * =======================================================
     * 18. SIMPAN STO MASAL (HANYA MENCATAT RIWAYAT BULANAN)
     * =======================================================
     */
    public function storeStoMasal(Request $request)
    {
        DB::beginTransaction();
        try {
            $parts = $request->input('part_no');
            if (!$parts || count($parts) == 0) {
                throw new \Exception("Tidak ada data part yang diinput.");
            }

            $prefix = 'STO-' . date('ym') . '-';
            
            $nextNum = 1;
            if (Schema::hasTable('sto_logs')) {
                $lastSto = DB::table('sto_logs')->where('doc_no', 'LIKE', $prefix . '%')->orderBy('id', 'desc')->first();
                $nextNum = $lastSto ? intval(substr($lastSto->doc_no, -3)) + 1 : 1;
            }
            $docNo = $prefix . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

            $stoId = DB::table('sto_logs')->insertGetId([
                'doc_no' => $docNo,
                'period' => date('Y-m'),
                'created_by' => auth()->user()->name ?? 'Administrator',
                'status' => 'RECORDED',
                'created_at' => now(),
                'updated_at' => now()
            ]);

            $rm_sys = $request->input('rm_sys');
            $wip_sys = $request->input('wip_sys');
            $fg_sys = $request->input('fg_sys');
            
            $rm_act = $request->input('rm_act');
            $wip_act = $request->input('wip_act');
            $fg_act = $request->input('fg_act');

            $details = [];
            foreach ($parts as $idx => $partNo) {
                $details[] = [
                    'sto_id' => $stoId,
                    'part_no' => $partNo,
                    'rm_sys' => $rm_sys[$idx] ?? 0,
                    'rm_act' => $rm_act[$idx] ?? 0,
                    'rm_diff' => ($rm_act[$idx] ?? 0) - ($rm_sys[$idx] ?? 0),
                    'wip_sys' => $wip_sys[$idx] ?? 0,
                    'wip_act' => $wip_act[$idx] ?? 0,
                    'wip_diff' => ($wip_act[$idx] ?? 0) - ($wip_sys[$idx] ?? 0),
                    'fg_sys' => $fg_sys[$idx] ?? 0,
                    'fg_act' => $fg_act[$idx] ?? 0,
                    'fg_diff' => ($fg_act[$idx] ?? 0) - ($fg_sys[$idx] ?? 0),
                    'created_at' => now()
                ];
            }

            DB::table('sto_log_details')->insert($details);

            DB::commit();
            return redirect()->back()->with('success', "✅ Laporan STO Berhasil Disimpan! Dokumen {$docNo} tercatat sebagai riwayat bulanan tanpa merubah stok di database.");
        } catch (\Exception $e) {
            DB::rollBack();
            if (str_contains($e->getMessage(), 'Base table or view not found')) {
                return redirect()->back()->with('error', "Fitur Simpan STO Backend sudah aktif, tapi tabel 'sto_logs' & 'sto_log_details' belum dibuat di database MySQL Anda. Silakan hubungi IT/Programmer untuk jalankan migration.");
            }
            return redirect()->back()->with('error', "Terjadi kesalahan: " . $e->getMessage());
        }
    }

    /**
     * 19. LIHAT DETAIL REKAPAN STO
     */
    public function stoDetail($id)
    {
        $sto = DB::table('sto_logs')->where('id', $id)->first();
        if (!$sto) {
            return redirect()->route('ppic.sto.index')->with('error', 'Dokumen STO tidak ditemukan.');
        }

        $details = DB::table('sto_log_details')
            ->leftJoin('parts', 'sto_log_details.part_no', '=', 'parts.part_no')
            ->select('sto_log_details.*', 'parts.part_name', 'parts.customer_code')
            ->where('sto_id', $id)
            ->orderBy('parts.part_no', 'asc')
            ->get();

        return view('PPIC.sto_detail', compact('sto', 'details'));
    }

    /**
     * 20. PRINT DETAIL REKAPAN STO (YANG SUDAH DISIMPAN)
     */
    public function printStoDetail($id)
    {
        $sto = DB::table('sto_logs')->where('id', $id)->first();
        if (!$sto) {
            return redirect()->route('ppic.sto.index')->with('error', 'Dokumen STO tidak ditemukan.');
        }

        $details = DB::table('sto_log_details')
            ->leftJoin('parts', 'sto_log_details.part_no', '=', 'parts.part_no')
            ->select('sto_log_details.*', 'parts.part_name', 'parts.customer_code')
            ->where('sto_id', $id)
            ->orderBy('parts.part_no', 'asc')
            ->get();

        return view('PPIC.print_sto_detail', compact('sto', 'details'));
    }

    /**
     * 21. MASTER BOM WELDING (INDEX, STORE, DESTROY)
     */
    public function bomIndex()
    {
        $boms = DB::table('part_boms')
            ->leftJoin('parts', 'part_boms.parent_part_no', '=', 'parts.part_no')
            ->select('part_boms.*', 'parts.part_name as parent_name', 'parts.customer_code')
            ->orderBy('part_boms.parent_part_no', 'asc')
            ->orderBy('part_boms.id', 'asc')
            ->get()
            ->groupBy('parent_part_no');

        $parentParts = DB::table('parts')->orderBy('part_no', 'asc')->get();
        $wipParts = DB::table('parts')->orderBy('part_no', 'asc')->get();
        $rmMaterials = DB::table('rm_stocks')->select('material_code', 'material_name')->distinct()->orderBy('material_code', 'asc')->get();

        return view('PPIC.bom_index', compact('boms', 'parentParts', 'wipParts', 'rmMaterials'));
    }

    public function bomStore(Request $request)
    {
        $request->validate([
            'parent_part_no'   => 'required',
            'source_type'      => 'required|array|min:1',
            'source_type.*'    => 'required|in:WIP,RM',
            'component_code'   => 'required|array|min:1',
            'component_code.*' => 'required|string',
            'qty_per_unit'     => 'required|array|min:1',
            'qty_per_unit.*'   => 'required|integer|min:1',
        ]);

        $insertData = [];
        $now = now();
        $parent = trim($request->parent_part_no);

        foreach ($request->component_code as $i => $compCode) {
            if (empty($compCode)) continue;

            $insertData[] = [
                'parent_part_no' => $parent,
                'component_code' => trim($compCode),
                'source_type'    => $request->source_type[$i],
                'qty_per_unit'   => (int) $request->qty_per_unit[$i],
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        if (!empty($insertData)) {
            DB::table('part_boms')->insert($insertData);
        }

        return redirect()->back()->with('success', count($insertData) . ' komponen BOM berhasil ditambahkan sekaligus.');
    }

    public function bomDestroy($id)
    {
        DB::table('part_boms')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Komponen BOM berhasil dihapus.');
    }

    /**
     * HELPER: PETAKAN OUT WIP DARI WELDING BATCHES KE CHILD PART BOM (JIKA ADA)
     */
    private function getWipOutMapped($includeHistory = false)
    {
        $wipBomsByParent = Schema::hasTable('part_boms')
            ? DB::table('part_boms')->where('source_type', 'WIP')->get()->groupBy('parent_part_no')
            : collect();

        $rawTotals = DB::table('welding_batches')
            ->select('part_no', DB::raw('SUM(qty_masuk) as total'))
            ->groupBy('part_no')
            ->get();

        $totals = [];
        foreach ($rawTotals as $row) {
            if (isset($wipBomsByParent[$row->part_no])) {
                foreach ($wipBomsByParent[$row->part_no] as $bom) {
                    $code = $bom->component_code;
                    $totals[$code] = ($totals[$code] ?? 0) + ((int)$row->total * (int)$bom->qty_per_unit);
                }
            } else {
                $totals[$row->part_no] = ($totals[$row->part_no] ?? 0) + (int)$row->total;
            }
        }

        $history = collect();
        if ($includeHistory) {
            $rawHistory = DB::table('welding_batches')->orderBy('id', 'desc')->take(2000)->get();
            foreach ($rawHistory as $b) {
                if (isset($wipBomsByParent[$b->part_no])) {
                    foreach ($wipBomsByParent[$b->part_no] as $bom) {
                        $item = clone $b;
                        $item->part_no    = $bom->component_code;
                        $item->qty_masuk  = (int)$b->qty_masuk * (int)$bom->qty_per_unit;
                        $item->keterangan = "BOM FOR: {$b->part_no} (x{$bom->qty_per_unit})";
                        $history->push($item);
                    }
                } else {
                    $history->push($b);
                }
            }
        }

        return [
            'totals'     => $totals,
            'history'    => $history,
            'bomParents' => $wipBomsByParent->keys()->toArray(),
        ];
    }
}