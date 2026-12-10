<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RmController;
use App\Http\Controllers\{
    AuthController, DashboardController, PurchaseOrderController, 
    DeliveryController, FgController, FgControlController, 
    WeldingStockController, StampingController, ProductionController, 
    CustomerController, PartController, DailyFgController, ProduksiController, 
    LineController, PPICController, ReportController, QualityGateController, WeldingMasterController
};

/*
|--------------------------------------------------------------------------
| 1. TOOLS & CACHE CLEANER
|--------------------------------------------------------------------------
*/
Route::get('/bersihkan-sistem', function() {
    \Artisan::call('route:clear');
    \Artisan::call('view:clear');
    \Artisan::call('config:clear');
    return "Sistem Berhasil Disinkronkan! Silakan kembali ke Dashboard.";
});

/*
|--------------------------------------------------------------------------
| 2. GUEST AREA (BELUM LOGIN)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/', fn() => redirect('/login'));
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.post');
    Route::get('/forgot', [AuthController::class, 'showForgot'])->name('forgot');
    Route::post('/forgot', [AuthController::class, 'resetPassword'])->name('forgot.post');
});

/*
|--------------------------------------------------------------------------
| 3. JALUR AJAX, SINKRONISASI & LIHAT SEMUA KAMAR (SEMUA ROLE LOGIN)
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::post('/profile/update', [AuthController::class, 'updateProfile'])->name('profile.update');

    // JALUR SINKRONISASI DATA (FIX DROPDOWN SAI/TMMIN)
    Route::get('/get-parts/{customer_code}', [PurchaseOrderController::class, 'getParts'])->name('po.get-parts');
    Route::get('/po/get-parts/{customer_code}', [PurchaseOrderController::class, 'getPartsByCustomer']);
    Route::get('/get-parts-and-specs/{customer}', [RmController::class, 'getPartsAndSpecs'])->name('rm.get_parts_specs');
    Route::get('/get-rm-data/{customer}', [RmController::class, 'getPartsAndSpecs']);
    Route::get('/production/get-parts/{customer}', [RmController::class, 'getPartsAndSpecs']);
    Route::get('/produksi/get-specs/{customer}', [ProduksiController::class, 'getSpecsByCustomer']);
    Route::get('/produksi/get-parts-by-spec', [ProduksiController::class, 'getPartsBySpec']);
    Route::get('/produksi/get-part-detail/{code}', [ProduksiController::class, 'getPartDetail']);
    Route::get('/produksi/get-bundles/{code}', [ProduksiController::class, 'getBundlesByPart']);
    Route::get('/produksi/get-bundles/{material_code?}', [ProduksiController::class, 'getBundlesByPart'])->name('produksi.get_bundles');
    Route::get('/ppic-api-data', [PPICController::class, 'apiData'])->name('ppic.api');
    Route::get('/ppic/get-batch-ng-details/{no_produksi}', [PPICController::class, 'getBatchNGDetails']);
    Route::get('/planning/ppic/check-rm-stock/{part_no}', [PPICController::class, 'checkRmStockAjax'])->name('ppic.checkRmStock');
    Route::get('/planning/ppic/check-wip-stock/{part_no}', [PPICController::class, 'checkWipStockAjax'])->name('ppic.checkWipStock');
    Route::get('/wos-delivery/check-stock/{part_no}', [DeliveryController::class, 'wosCheckStock'])->name('delivery.wos.checkStock');

    // HALAMAN / KAMAR BACA (VIEW / HISTORY / PRINT / MONITORING) UNTUK SEMUA ROLE
    Route::get('/inventory-welding', [WeldingStockController::class, 'index'])->name('welding.index');
    Route::get('/welding-vault', [WeldingStockController::class, 'history'])->name('welding.history');
    Route::get('/welding-history-prod', [WeldingStockController::class, 'historyWelding'])->name('welding.history.weldig');
    Route::get('/history-welding', [WeldingStockController::class, 'historyWelding'])->name('welding.historyWelding');
    Route::get('/inventory-welding/daily-recap', [WeldingStockController::class, 'dailyRecap'])->name('welding.daily_recap');
    Route::get('/inventory-welding/monthly-recap', [WeldingStockController::class, 'recap'])->name('welding.recap');

    Route::get('/monitoring-produksi', [ProduksiController::class, 'index'])->name('produksi.index');
    Route::get('/stamping-production', [StampingController::class, 'index'])->name('stamping.index');
    Route::get('/produksi/history', [ProduksiController::class, 'history'])->name('produksi.history');
    Route::get('/ng-report', [ProduksiController::class, 'report'])->name('produksi.report');

    Route::get('/quality-control-room', [QualityGateController::class, 'index'])->name('quality.index');
    Route::get('/quality/history', [QualityGateController::class, 'history'])->name('quality.history');

    Route::get('/stock-fg', [FgController::class, 'index'])->name('fg.index');
    Route::get('/finished-goods/recap', [FgController::class, 'monthlyRecap'])->name('fg.recap');
    Route::get('/finished-goods/print', [FgController::class, 'printRecap'])->name('fg.print');

    Route::get('/rm-inventory', [RmController::class, 'storeIndex'])->name('rm.store');
    Route::get('/rm-monitoring', [RmController::class, 'storeIndex'])->name('rm.index');
    Route::get('/rm/mutation', [RmController::class, 'rmMutation'])->name('rm.mutation');
    Route::get('/rm/po-supplier', [RmController::class, 'poSupplierIndex'])->name('rm.po_supplier_index');
    Route::get('/rm/po-supplier-node', [RmController::class, 'poSupplierIndex'])->name('rm.po_supplier');
    Route::get('/rm/po-history', [RmController::class, 'poSupplierHistory'])->name('rm.po_supplier_history');
    Route::get('/rm/po-print/{id}', [RmController::class, 'printPO'])->name('rm.print_po');
    Route::get('/rm-log-print', [RmController::class, 'recapLogPrint'])->name('rm.log_print');
    Route::get('/rm-recap-print', [RmController::class, 'recapPrint'])->name('rm.recap_print');

    Route::get('/po-customer', [PurchaseOrderController::class, 'index'])->name('po-customer.index');
    Route::get('/po/history', [PurchaseOrderController::class, 'history'])->name('po.history');
    Route::get('/delivery', [DeliveryController::class, 'index'])->name('delivery.index');
    Route::get('/delivery/history', [DeliveryController::class, 'history'])->name('delivery.history');
    Route::get('/delivery/print/{no_sj}', [DeliveryController::class, 'print'])->name('delivery.print')->where('no_sj', '.*');
    Route::get('/delivery/print-rekap-po/{po_number}', [DeliveryController::class, 'printRekapPO'])->name('delivery.print-rekap-po')->where('po_number', '.*');
    Route::get('/delivery/label/{no_sj}', [DeliveryController::class, 'printLabel'])->name('delivery.label')->where('no_sj', '.*');
    Route::get('/wos-delivery', [DeliveryController::class, 'wosIndex'])->name('delivery.wos.index');
    Route::get('/wos-delivery/print', [DeliveryController::class, 'wosPrint'])->name('delivery.wos.print');

    Route::get('/ppic-planning', [PPICController::class, 'index'])->name('ppic.index');
    Route::get('/ppic/dashboard', [PPICController::class, 'index'])->name('ppic.dashboard');
    Route::get('/ppic/inventory-trace', [PPICController::class, 'inventoryTrace'])->name('ppic.inventory.trace');
    Route::get('/ppic/inventory-trace/print', [PPICController::class, 'printInventoryTrace'])->name('ppic.inventory.trace.print');
    Route::get('/ppic/inventory-trace/print-summary', [PPICController::class, 'printInventorySummary'])->name('ppic.inventory.trace.print_summary');
    Route::get('/ppic/sto', [PPICController::class, 'stockOpname'])->name('ppic.sto.index');
    Route::get('/ppic/sto/print', [PPICController::class, 'printSto'])->name('ppic.sto.print');
    Route::get('/ppic/sto/print-detail/{id}', [PPICController::class, 'printStoDetail'])->name('ppic.sto.print_detail');
    Route::get('/ppic/sto/detail/{id}', [PPICController::class, 'stoDetail'])->name('ppic.sto.detail');
    Route::get('/ppic/bom', [PPICController::class, 'bomIndex'])->name('ppic.bom.index');
    Route::get('/ppic/quality-hub', [PPICController::class, 'qualityHub'])->name('ppic.quality.hub');
    Route::get('/ppic/welding/print-wos/{date}/{line_code}', [PPICController::class, 'printWosWelding'])->name('ppic.welding.print_wos');
    Route::get('/ppic/welding/print-serah-terima/{date}/{line_code}', [PPICController::class, 'printSerahTerimaWelding'])->name('ppic.welding.print_serah_terima');
    Route::get('/ppic/welding/wos/print/{date}/{line_code}', [PPICController::class, 'printWosWelding']);
    Route::get('/ppic/welding/bprm/print/{date}/{line_code}', [PPICController::class, 'printSerahTerimaWelding'])->name('ppic.welding.print_bprm');
    Route::get('/ppic/welding/report/print', [PPICController::class, 'printWeldingReport'])->name('ppic.welding.print_report');
    Route::get('/planning/ppic/print-wos-small/{date}/{shift}/{line_code}', [PPICController::class, 'printWosSmall'])->name('ppic.print.wos.small');
    Route::get('/planning/ppic/print-serahterima-small/{date}/{shift}/{line_code}', [PPICController::class, 'printSerahTerimaSmall'])->name('ppic.print.serahterima.small');
    Route::get('/planning/mps/print-wos-small/{date}/{shift}/{line_code}', [PPICController::class, 'printWosSmall']);
    Route::get('/planning/mps/print-serahterima-small/{date}/{shift}/{line_code}', [PPICController::class, 'printSerahTerimaSmall']);
    Route::get('/planning/mps', [PPICController::class, 'mpsIndex'])->name('ppic.mps.index');
    Route::get('/planning/ppic/mps-small', [PPICController::class, 'mpsSmallIndex'])->name('ppic.mps.small');
    Route::get('/planning/mps/small', [PPICController::class, 'mpsSmallIndex']);
    Route::get('/planning/ppic/monthly-matrix', [PPICController::class, 'monthlyMatrix'])->name('ppic.monthly.matrix');
    Route::get('/planning/ppic/mps/wos/print/{date}/{shift}/{line_code}', [PPICController::class, 'printWos'])->name('ppic.wos.print');
    Route::get('/planning/ppic/wos/print-bundle/{date}', [PPICController::class, 'printWosBundle'])->name('ppic.wos.print_bundle');
    Route::get('/planning/ppic-welding/intelligence', [PPICController::class, 'weldingIndex'])->name('ppic.welding.index');
    Route::get('/planning/ppic-welding/mps', [PPICController::class, 'weldingMps'])->name('ppic.welding.mps');
    Route::get('/planning/ppic-welding/quality', [PPICController::class, 'weldingQualityHub'])->name('ppic.welding.quality');
    Route::get('/planning/welding-master/lines', [WeldingMasterController::class, 'lineIndex'])->name('welding.master.lines');
    Route::get('/planning/welding-master/ng', [WeldingMasterController::class, 'ngIndex'])->name('welding.master.ng');

    // DATA REGISTRY (LIHAT INDEX & SHOW BISA DIAKSES STAFF PPIC & KEPALA PPIC)
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('/parts', [PartController::class, 'index'])->name('parts.index');
    Route::get('/parts/{part}', [PartController::class, 'show'])->name('parts.show');
    Route::get('/line', [LineController::class, 'index'])->name('line.index');
    Route::get('/line/{line}', [LineController::class, 'show'])->name('line.show');
    Route::get('/fg-daily', [DailyFgController::class, 'index'])->name('fg-daily.index');
    Route::get('/fg-daily/{fg_daily}', [DailyFgController::class, 'show'])->name('fg-daily.show');
});

/*
|--------------------------------------------------------------------------
| 4. INPUT PRODUKSI (STAMPING TERMINAL & WELDING TERMINAL)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:produksi,kepala_ppic'])->group(function () {
    Route::post('/welding/deploy', [WeldingStockController::class, 'deployWelding'])->name('welding.deploy');
    Route::put('/inventory-welding/start/{id}', [WeldingStockController::class, 'startWelding'])->name('welding.start');
    Route::put('/inventory-welding/finish/{id}', [WeldingStockController::class, 'finishWelding'])->name('welding.finish');

    Route::post('/monitoring-produksi/store', [ProduksiController::class, 'store'])->name('produksi.store');
    Route::post('/stamping-production/store', [StampingController::class, 'store'])->name('stamping.store');
    Route::put('/produksi/report-problem/{id}', [ProduksiController::class, 'reportProblem'])->name('produksi.report_problem');
});

/*
|--------------------------------------------------------------------------
| 5. INPUT QUALITY GATE
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:quality,kepala_ppic'])->group(function () {
    Route::post('/quality-control-approve/{type}/{id}', [QualityGateController::class, 'approve'])->name('quality.approve');
    Route::get('/quality/print-label-partial-qc', [QualityGateController::class, 'printLabelPartialQC'])->name('quality.print_label_partial_qc');
});

/*
|--------------------------------------------------------------------------
| 6. INPUT ADMINISTRASI, LOGISTIK & TAMBAH DATA REGISTER (STAFF PPIC & KEPALA PPIC)
|--------------------------------------------------------------------------
| Staff PPIC bisa membuka kamar & menambah data, tapi tidak boleh edit/hapus.
*/
Route::middleware(['auth', 'role:staff_ppic,kepala_ppic'])->group(function () {
    Route::post('/po-customer/store', [PurchaseOrderController::class, 'store'])->name('po.store');
    Route::post('/delivery/store', [DeliveryController::class, 'store'])->name('delivery.store');
    Route::get('/delivery/create/{po_number}', [DeliveryController::class, 'create'])->name('delivery.create')->where('po_number', '.*');
    Route::post('/wos-delivery', [DeliveryController::class, 'wosStore'])->name('delivery.wos.store');

    Route::post('/rm/po-supplier/store', [RmController::class, 'poSupplierStore'])->name('rm.po_supplier_store');
    Route::post('/rm/po-arrival/{id}', [RmController::class, 'poArrivalStore'])->name('rm.po_arrival_store');
    Route::post('/rm/store-batch', [RmController::class, 'storeBatch'])->name('rm.store_batch');
    Route::post('/rm-incoming', [RmController::class, 'incomingStore'])->name('rm.incoming');
    Route::post('/rm-production-out', [RmController::class, 'productionStore'])->name('rm.production_out');
    Route::post('/rm/assign-part', [RmController::class, 'assignPart'])->name('rm.assign_part_to_unit');

    Route::get('/stock-fg/create', [FgController::class, 'create'])->name('fg.create');
    Route::post('/stock-fg/store', [FgController::class, 'store'])->name('fg.store');
    Route::post('/fg/send-to-po', [FgController::class, 'sendToPo'])->name('fg.send_to_po');

    Route::post('/planning/mps/store', [PPICController::class, 'mpsStore'])->name('ppic.mps.store');
    Route::post('/planning/ppic/monthly-matrix/save', [PPICController::class, 'saveMatrixAjax'])->name('ppic.monthly.ajax_save');
    Route::post('/planning/ppic-welding/mps/store', [PPICController::class, 'weldingMpsStore'])->name('ppic.welding.mps_store');
    Route::post('/ppic/bom/store', [PPICController::class, 'bomStore'])->name('ppic.bom.store');
    Route::post('/ppic/sto/store', [PPICController::class, 'storeStoMasal'])->name('ppic.sto.store');
    Route::put('/ppic/resume-batch/{id}', [PPICController::class, 'resumeBatch'])->name('ppic.resume_batch');
    Route::put('/ppic/close-batch/{id}', [PPICController::class, 'closeBatch'])->name('ppic.close_batch');

    // Create / Store Data Register (Staff PPIC boleh tambah, edit/hapus hanya Kepala PPIC)
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/parts/create', [PartController::class, 'create'])->name('parts.create');
    Route::post('/parts', [PartController::class, 'store'])->name('parts.store');
    Route::get('/line/create', [LineController::class, 'create'])->name('line.create');
    Route::post('/line', [LineController::class, 'store'])->name('line.store');
    Route::get('/fg-daily/create', [DailyFgController::class, 'create'])->name('fg-daily.create');
    Route::post('/fg-daily', [DailyFgController::class, 'store'])->name('fg-daily.store');
});

/*
|--------------------------------------------------------------------------
| 7. EDIT & HAPUS SEMUA DATA (HANYA KEPALA PPIC / ADMINISTRATOR)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:kepala_ppic'])->group(function () {
    // PO & Delivery Adjustments
    Route::put('/po/update-qty', [PurchaseOrderController::class, 'updateQty'])->name('po.update_qty');
    Route::put('/po/update-header/{po_number}', [PurchaseOrderController::class, 'updateHeader'])->name('po.update')->where('po_number', '.*');
    Route::get('/po/edit/{id}', [PurchaseOrderController::class, 'edit'])->name('po.edit');
    Route::delete('/po/delete/{id}', [PurchaseOrderController::class, 'destroy'])->name('po.destroy');
    Route::put('/delivery/update', [DeliveryController::class, 'update'])->name('delivery.update');
    Route::put('/wos-delivery/{id}', [DeliveryController::class, 'wosUpdateActual'])->name('delivery.wos.updateActual');

    // Planning, WOS, BOM & Welding Master Adjustments
    Route::match(['put', 'post'], '/planning/ppic/mps/wos/update/{id}', [PPICController::class, 'updateWos'])->name('ppic.wos.update');
    Route::put('/planning/mps/update-wos/{id}', [PPICController::class, 'updateWos']);
    Route::put('/ppic/welding/mps/update/{id}', [PPICController::class, 'updateWosWelding'])->name('ppic.welding.update_wos');
    Route::delete('/ppic/bom/{id}', [PPICController::class, 'bomDestroy'])->name('ppic.bom.destroy');

    Route::post('/planning/welding-master/lines/store', [WeldingMasterController::class, 'lineStore'])->name('welding.master.line_store');
    Route::delete('/planning/welding-master/lines/destroy/{id}', [WeldingMasterController::class, 'lineDestroy'])->name('welding.master.line_destroy');
    Route::post('/planning/welding-master/ng/store', [WeldingMasterController::class, 'ngStore'])->name('welding.master.ng_store');
    Route::delete('/planning/welding-master/ng/destroy/{id}', [WeldingMasterController::class, 'ngDestroy'])->name('welding.master.ng.destroy');

    // RM, FG, Master Data, Produksi & Quality Adjustments
    Route::post('/rm/store-master', [RmController::class, 'storeMasterSpec'])->name('rm.store_master');
    Route::post('/rm/store-master-spec', [RmController::class, 'storeMasterSpec'])->name('rm.store_master_spec');
    Route::put('/rm/store/update/{id}', [RmController::class, 'update'])->name('rm.update');
    Route::put('/rm/unit-update/{id}', [RmController::class, 'updateUnit'])->name('rm.unit_update');
    Route::post('/rm/update-unit-pcs', [RmController::class, 'updateUnitPcs'])->name('rm.update_unit_pcs');
    Route::post('/rm/update-alias', [RmController::class, 'updateAlias'])->name('rm.update_alias');
    Route::post('/rm/assign-part', [RmController::class, 'assignPart'])->name('rm.assign_part');
    Route::delete('/rm/delete/{id}', [RmController::class, 'destroy'])->name('rm.destroy');
    Route::delete('/rm/remove-part/{id}', [RmController::class, 'removePartFromUnit'])->name('rm.remove_part_from_unit');

    Route::get('/stock-fg/{id}/edit', [FgController::class, 'edit'])->name('fg.edit');
    Route::put('/stock-fg/{id}', [FgController::class, 'update'])->name('fg.update');
    Route::delete('/fg/delete/{id}', [FgController::class, 'destroy'])->name('fg.destroy');
    Route::post('/welding-stock/update/{id}', [WeldingStockController::class, 'updateStock'])->name('welding.stock.update');
    Route::put('/inventory-welding/update-master', [WeldingStockController::class, 'updateMaster'])->name('welding.update_master');

    // Edit & Hapus Data Register (Hanya Kepala PPIC)
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::match(['put', 'patch'], '/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

    Route::get('/parts/{part}/edit', [PartController::class, 'edit'])->name('parts.edit');
    Route::match(['put', 'patch'], '/parts/{part}', [PartController::class, 'update'])->name('parts.update');
    Route::delete('/parts/{part}', [PartController::class, 'destroy'])->name('parts.destroy');

    Route::get('/line/{line}/edit', [LineController::class, 'edit'])->name('line.edit');
    Route::match(['put', 'patch'], '/line/{line}', [LineController::class, 'update'])->name('line.update');
    Route::delete('/line/{line}', [LineController::class, 'destroy'])->name('line.destroy');

    Route::get('/fg-daily/{fg_daily}/edit', [DailyFgController::class, 'edit'])->name('fg-daily.edit');
    Route::match(['put', 'patch'], '/fg-daily/{fg_daily}', [DailyFgController::class, 'update'])->name('fg-daily.update');
    Route::delete('/fg-daily/{fg_daily}', [DailyFgController::class, 'destroy'])->name('fg-daily.destroy');

    Route::put('/monitoring-produksi/update-result/{id}', [ProduksiController::class, 'updateResult'])->name('produksi.update_result');
    Route::post('/produksi/update-result/{id}', [ProduksiController::class, 'updateResult'])->name('produksi.updateResult');
    Route::post('/produksi/resolve/{id}', [ProduksiController::class, 'resolveInterruption'])->name('produksi.resolve_interruption');
    Route::post('/produksi/return/{id}', [ProduksiController::class, 'returnToRM'])->name('produksi.return');
    Route::delete('/production/{id}', [ProductionController::class, 'destroy'])->name('production.destroy');
    Route::delete('/quality-control-delete/{type}/{id}', [QualityGateController::class, 'destroy'])->name('quality.destroy');
});