<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class WeldingStockController extends Controller
{
    /**
     * 1. TERMINAL HUB LIVE
     */
    public function index(Request $request)
    {
        $date = $request->date ?? date('Y-m-d');
        $outMap = $this->getMappedWeldingOut($date, $date);

        $inventoryWelding = DB::table('finished_goods')
            ->select(
                'id',
                'part_no',
                'part_name',
                'customer',
                'welding_stock as live_stock',
                'needs_per_day',
                'min_stock_pcs',
                'max_stock_pcs'
            )
            ->where(function($q) {
                $q->where('welding_stock', '>', 0)
                  ->orWhereExists(function ($query) {
                      $query->select(DB::raw(1))
                            ->from('parts')
                            ->whereRaw("REPLACE(parts.part_no, ' ', '') = REPLACE(finished_goods.part_no, ' ', '')")
                            ->where('next_process', 'WELDING');
                  });
            })
            ->get()
            ->map(function($item) use ($date, $outMap) {
                $cleanPart = str_replace([' ', '-'], '', trim($item->part_no));

                $in_stamping = DB::table('production_logs')
                    ->whereRaw("REPLACE(REPLACE(part_no, ' ', ''), '-', '') = ?", [$cleanPart])
                    ->where('process_type', 'WELDING')
                    ->whereDate('created_at', $date)
                    ->sum('qty') ?? 0;

                $in_return = DB::table('quality_inspections')
                    ->whereRaw("REPLACE(REPLACE(part_no, ' ', ''), '-', '') = ?", [$cleanPart])
                    ->where('origin', 'WELDING')
                    ->whereDate('created_at', $date)
                    ->sum('qty_ret') ?? 0;

                // OUT sudah dipetakan ke child part WIP jika part induk punya BOM
                $out_welding = $outMap[$cleanPart] ?? 0;

                $item->init = $item->live_stock - ($in_stamping + $in_return) + $out_welding;
                $item->in_s = $in_stamping;
                $item->in_r = $in_return; 
                $item->out = $out_welding;
                $item->run = ($item->live_stock > 0) ? round($item->live_stock / 50, 1) : 0;

                return $item;
            });

        $weldingLines = DB::table('line_welding')->get();
        $listNG = DB::table('master_ngs')->whereIn('category', ['WELDING', 'GENERAL'])->orderBy('ng_name', 'asc')->get();

        $activeWelding = DB::table('welding_batches')
            ->leftJoin('finished_goods', function($join) {
                $join->on(DB::raw("REPLACE(welding_batches.part_no, ' ', '')"), '=', DB::raw("REPLACE(finished_goods.part_no, ' ', '')"));
            })
            ->leftJoin('line_welding', 'welding_batches.line_id', '=', 'line_welding.id')
            ->select(
                'welding_batches.*', 
                'finished_goods.customer', 
                'finished_goods.part_name', 
                'line_welding.nama_line as nama_mesin',
                'line_welding.kode_line'
            )
            ->where(function($q) {
                $q->whereIn('welding_batches.status', ['PENDING', 'PROSES'])
                  ->orWhere('welding_batches.qty_return', '>', 0); 
            })
            ->get();

        $availableCustomers = $inventoryWelding->pluck('customer')->unique()->filter();

        return view('welding.welding_index', compact('date', 'activeWelding', 'availableCustomers', 'inventoryWelding', 'weldingLines', 'listNG'));
    }

    /**
     * 2. DEPLOY WELDING (Sesuai untuk Shift 1 & 2)
     */
    public function deployWelding(Request $request)
    {
        $qty_ambil = (int)$request->qty_ambil;
        $part_no = $request->part_no;
        $line_id = $request->line_id;
        $shift = $request->shift; 
        $cleanPart = str_replace(' ', '', trim($part_no));

        DB::beginTransaction();
        try {
            $fg = DB::table('finished_goods')
                ->whereRaw("REPLACE(part_no, ' ', '') = ?", [$cleanPart])
                ->first();

            if (!$fg || $fg->welding_stock < $qty_ambil) {
                throw new \Exception("Stok tidak mencukupi ! Tersedia: " . ($fg->welding_stock ?? 0));
            }

            DB::table('finished_goods')
                ->where('id', $fg->id)
                ->decrement('welding_stock', $qty_ambil, ['updated_at' => now()]);

            DB::table('welding_batches')->insert([
                'no_produksi_stamping' => 'WLD-' . date('Ymd-His'), 
                'part_no'              => $part_no,
                'line_id'              => $line_id,
                'qty_masuk'            => $qty_ambil,
                'shift'                => $shift, 
                'status'               => 'PENDING',
                'created_at'           => now(),
                'updated_at'           => now()
            ]);

            DB::commit();
            return back()->with('success', "Berhasil deploy $qty_ambil Pcs ke area Welding.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * 3. START OPERATION
     */
    public function startWelding($id)
    {
        DB::table('welding_batches')->where('id', $id)->update([
            'status' => 'PROSES',
            'updated_at' => now()
        ]);
        return back()->with('success', 'Proses pengelasan telah dimulai.');
    }

    /**
     * 4. FINISH WELDING
     */
    public function finishWelding(Request $request, $id)
    {
        $batch = DB::table('welding_batches')->where('id', $id)->first();
        if (!$batch) return back()->with('error', 'Data batch tidak ditemukan.');

        $qty_ok = (int)$request->qty_ok;
        $qty_ng = (int)$request->qty_ng;
        $qty_sisa_ke_rak = (int)$request->qty_return; 

        $target = ($batch->qty_return > 0) ? $batch->qty_return : $batch->qty_masuk;

        if (($qty_ok + $qty_ng + $qty_sisa_ke_rak) != $target) {
            return back()->with('error', "Total input ($qty_ok + $qty_ng + $qty_sisa_ke_rak) tidak sesuai target ($target)!");
        }

        DB::beginTransaction();
        try {
            DB::table('welding_batches')->where('id', $id)->update([
                'qty_ok'     => $batch->qty_ok + $qty_ok, 
                'qty_ng'     => $batch->qty_ng + $qty_ng,
                'qty_return' => 0, 
                'status'     => 'COMPLETED', 
                'keterangan' => $request->keterangan,
                'updated_at' => now()
            ]);

            if ($qty_sisa_ke_rak > 0) {
                DB::table('finished_goods')
                    ->where('part_no', $batch->part_no)
                    ->increment('welding_stock', $qty_sisa_ke_rak);

                DB::table('quality_inspections')->insert([
                    'batch_no'      => $batch->no_produksi_stamping,
                    'origin'        => 'WELDING',
                    'part_no'       => $batch->part_no,
                    'qty_from_prod' => $target,
                    'qty_ok'        => 0,
                    'qty_ng'        => 0,
                    'qty_ret'       => $qty_sisa_ke_rak,
                    'inspector'     => 'OPERATOR_FINISH',
                    'status'        => 'RETURN_TO_RACK',
                    'created_at'    => now(),
                    'updated_at'    => now()
                ]);
            }

            $actualId = $this->syncToQualityGate($id, $qty_ok, $qty_ng);

            if ($request->has('ng_detail_type') && $actualId) {
                foreach ($request->ng_detail_type as $key => $type) {
                    $qDetail = (int)$request->ng_detail_qty[$key];
                    if ($qDetail > 0) {
                        DB::table('welding_ng_logs')->insert([
                            'actual_id'   => $actualId,
                            'no_produksi' => $batch->no_produksi_stamping,
                            'ng_type'     => $type,
                            'qty'         => $qDetail,
                            'created_at'  => now()
                        ]);
                    }
                }
            }

            DB::commit();
            return back()->with('success', 'Batch Berhasil Diselesaikan.');
        } catch (\Exception $e) { 
            DB::rollBack(); 
            return back()->with('error', 'Gagal: ' . $e->getMessage()); 
        }
    }

    /**
     * 4.1 SINKRONISASI KE QC DASHBOARD (Fixed: Berdasarkan Shift)
     */
    private function syncToQualityGate($weldingId, $qtyOk, $qtyNg)
    {
        $batch = DB::table('welding_batches')
            ->leftJoin('line_welding', 'welding_batches.line_id', '=', 'line_welding.id')
            ->where('welding_batches.id', $weldingId)
            ->select('welding_batches.*', 'line_welding.kode_line')
            ->first();

        if (!$batch) return null;

        $dateOnly = date('Y-m-d');
        $lineName = $batch->kode_line ?? 'WELDING AREA';
        $shift = $batch->shift ?? 'Pagi'; 

        $actual = DB::table('welding_actuals')
            ->whereRaw("REPLACE(part_no, ' ', '') = REPLACE(?, ' ', '')", [$batch->part_no])
            ->where('line_code', $lineName)
            ->where('shift', $shift) 
            ->whereDate('created_at', $dateOnly)
            ->first();

        if ($actual) {
            DB::table('welding_actuals')->where('id', $actual->id)->update([
                'qty_ok' => $actual->qty_ok + $qtyOk,
                'qty_ng' => $actual->qty_ng + $qtyNg,
                'updated_at' => now()
            ]);
            return $actual->id;
        } else {
            return DB::table('welding_actuals')->insertGetId([
                'part_no'    => $batch->part_no,
                'line_code'  => $lineName,
                'shift'      => $shift, 
                'qty_ok'     => $qtyOk,
                'qty_ng'     => $qtyNg,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }

    /**
     * 5. HISTORY MUTASI STOK
     */
    public function history(Request $request)
    {
        $customerFilter = $request->customer;
        $startDate = $request->start_date ?? date('Y-m-d');
        $endDate = $request->end_date ?? date('Y-m-d');
        $clients = DB::table('customers')->get();

        $outPeriodMap = $this->getMappedWeldingOut($startDate, $endDate);
        $futureOutMap = $this->getMappedWeldingOut(null, null, $endDate);

        $query = DB::table('finished_goods')->select('part_no', 'part_name', 'customer', 'welding_stock');
        if ($customerFilter && $customerFilter != 'ALL') { $query->where('customer', trim($customerFilter)); }

        $historyData = $query->get()->map(function($item) use ($startDate, $endDate, $outPeriodMap, $futureOutMap) {
            $cleanPart = str_replace([' ', '-'], '', trim($item->part_no));
            $in_stamp = DB::table('production_logs')->whereRaw("REPLACE(REPLACE(part_no, ' ', ''), '-', '') = ?", [$cleanPart])->where('process_type', 'WELDING')->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate])->sum('qty') ?? 0;
            $in_ret = DB::table('quality_inspections')->whereRaw("REPLACE(REPLACE(part_no, ' ', ''), '-', '') = ?", [$cleanPart])->where('origin', 'WELDING')->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate])->sum('qty_ret') ?? 0;
            $out_period = $outPeriodMap[$cleanPart] ?? 0;

            $item->in_s = $in_stamp;
            $item->in_r = $in_ret;
            $item->total_in = $in_stamp + $in_ret;
            $item->total_out = $out_period;
            
            $future_in = DB::table('production_logs')->whereRaw("REPLACE(REPLACE(part_no, ' ', ''), '-', '') = ?", [$cleanPart])->where('process_type', 'WELDING')->whereDate('created_at', '>', $endDate)->sum('qty') ?? 0;
            $future_out = $futureOutMap[$cleanPart] ?? 0;

            $item->stock_akhir = ($item->welding_stock ?? 0) - $future_in + $future_out;
            $item->stock_awal = $item->stock_akhir - $item->total_in + $item->total_out;

            return $item;
        })->filter(function($i) { return ($i->stock_awal != 0 || $i->total_in > 0 || $i->total_out > 0 || $i->stock_akhir != 0); });

        return view('welding.welding_history', compact('historyData', 'clients', 'customerFilter', 'startDate', 'endDate'));
    }

    /**
     * 6. HISTORY BATCH WELDING
     */
    public function historyWelding(Request $request)
    {
        $startDate = $request->start_date ?? date('Y-m-d');
        $endDate = $request->end_date ?? date('Y-m-d');
        $searchWos = $request->wos ?? null;

        $query = DB::table('welding_batches')
            ->leftJoin('line_welding', 'welding_batches.line_id', '=', 'line_welding.id')
            ->where('status', 'COMPLETED')
            ->whereBetween(DB::raw('DATE(welding_batches.updated_at)'), [$startDate, $endDate]);

        if ($searchWos) {
            $query->where('welding_batches.no_produksi_stamping', 'LIKE', "%{$searchWos}%");
        }

        $historyData = $query->select('welding_batches.*', 'line_welding.kode_line', 'line_welding.nama_line')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(function($h) {
                $h->ng_details = DB::table('welding_ng_logs')->where('no_produksi', $h->no_produksi_stamping)->get();
                return $h;
            });

        return view('welding.welding_history_weldig', compact('historyData', 'startDate', 'endDate', 'searchWos'));
    }

    /**
     * 7. UPDATE STOCK WIP, DELIVERY PER DAY & MIN/MAX
     */
    public function updateStock(Request $request, $id)
    {
        $request->validate([
            'welding_stock' => 'required|integer|min:0',
            'needs_per_day' => 'nullable|integer|min:0',
            'min_stock_pcs' => 'nullable|integer|min:0',
            'max_stock_pcs' => 'nullable|integer|min:0',
        ]);

        DB::table('finished_goods')->where('id', $id)->update([
            'welding_stock' => (int) $request->welding_stock,
            'needs_per_day' => (int) ($request->needs_per_day ?? 0),
            'min_stock_pcs' => (int) ($request->min_stock_pcs ?? 0),
            'max_stock_pcs' => (int) ($request->max_stock_pcs ?? 0),
            'updated_at'    => now(),
        ]);

        return back()->with('success', 'Data Stok WIP, Delivery/Day & Min-Max berhasil diperbarui!');
    }

    /**
     * HELPER: PETAKAN OUT WELDING KE CHILD PART BOM (WIP) JIKA ADA
     */
    private function getMappedWeldingOut($startDate = null, $endDate = null, $afterDate = null)
    {
        $wipBomsByParent = [];
        if (Schema::hasTable('part_boms')) {
            $boms = DB::table('part_boms')->where('source_type', 'WIP')->get();
            foreach ($boms as $bom) {
                $parentKey = str_replace([' ', '-'], '', trim($bom->parent_part_no));
                $wipBomsByParent[$parentKey][] = $bom;
            }
        }

        $query = DB::table('welding_batches')
            ->select('part_no', DB::raw('SUM(qty_masuk) as total'))
            ->groupBy('part_no');

        if ($startDate && $endDate) {
            if ($startDate === $endDate) {
                $query->whereDate('created_at', $startDate);
            } else {
                $query->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate]);
            }
        } elseif ($afterDate) {
            $query->whereDate('created_at', '>', $afterDate);
        }

        $totals = [];
        foreach ($query->get() as $row) {
            $partKey = str_replace([' ', '-'], '', trim($row->part_no));
            if (isset($wipBomsByParent[$partKey])) {
                foreach ($wipBomsByParent[$partKey] as $bom) {
                    $childKey = str_replace([' ', '-'], '', trim($bom->component_code));
                    $totals[$childKey] = ($totals[$childKey] ?? 0) + ((int)$row->total * (int)$bom->qty_per_unit);
                }
            } else {
                $totals[$partKey] = ($totals[$partKey] ?? 0) + (int)$row->total;
            }
        }

        return $totals;
    }
}