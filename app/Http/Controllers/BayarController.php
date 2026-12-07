<?php

namespace App\Http\Controllers;

use App\Models\Bayar;
use App\Models\Nota;
use Illuminate\Http\Request;
use Midtrans\Config;
use Midtrans\Snap;

class BayarController extends Controller
{
    // Pelanggan memilih Cash atau TF
    public function store(Request $request, Nota $nota)
    {
        $data = $request->validate(['metode' => 'required|in:cash,transfer']);

        $bayar = Bayar::create([
            'nota_id' => $nota->id,
            'kode'    => 'CHR-' . $nota->id . '-' . time(),
            'metode'  => $data['metode'],
            'jumlah'  => (int) $nota->total,   // sesuaikan nama kolom total di tabel nota
        ]);

        if ($data['metode'] === 'cash') {
            return redirect()->route('nota.show', $nota)   // sesuaikan nama route
                ->with('success', 'Silakan bayar tunai di kasir.');
        }

        Config::$serverKey    = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized  = true;
        Config::$is3ds        = true;

        $token = Snap::getSnapToken([
            'transaction_details' => [
                'order_id'     => $bayar->kode,
                'gross_amount' => $bayar->jumlah,
            ],
            'enabled_payments' => ['bca_va', 'bni_va', 'bri_va', 'permata_va', 'other_va'],
        ]);

        $bayar->update(['snap_token' => $token]);

        return view('bayar.bayar', compact('bayar'));
    }

    // Dipanggil oleh Midtrans (webhook), bukan oleh pelanggan
    public function notifikasi(Request $request)
    {
        $bayar = Bayar::where('kode', $request->input('order_id'))->first();

        if (! $bayar) {
            return response()->json(['ok' => false], 404);
        }

        try {
            $this->sinkronStatus($bayar);
        } catch (\Throwable $e) {
            \Log::error('Midtrans sinkron gagal: ' . $e->getMessage());
            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true]);
    }

    // Admin/kasir menandai pembayaran tunai lunas
    public function tandaiLunas(Bayar $bayar)
    {
        abort_unless($bayar->metode === 'cash', 403);

        $bayar->update(['status' => 'lunas', 'dibayar_pada' => now()]);

        return back()->with('success', 'Pembayaran tunai dicatat.');
    }

    private function sinkronStatus(Bayar $bayar): string
    {
        Config::$serverKey    = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized  = true;
        Config::$is3ds        = true;

        $hasil = (array) \Midtrans\Transaction::status($bayar->kode);

        $status = match ($hasil['transaction_status'] ?? '') {
            'settlement', 'capture'     => 'lunas',
            'expire'                    => 'kedaluwarsa',
            'deny', 'cancel', 'failure' => 'gagal',
            default                     => 'menunggu',
        };

        $bayar->update([
            'status'       => $status,
            'dibayar_pada' => $status === 'lunas' ? ($bayar->dibayar_pada ?? now()) : null,
        ]);

        return $status;
    }

    public function selesai(Bayar $bayar)
    {
        try {
            $this->sinkronStatus($bayar);
        } catch (\Throwable $e) {
            \Log::error('Midtrans sinkron gagal: ' . $e->getMessage());
        }

        return redirect()->route('nota.show', $bayar->nota_id);
    }
}