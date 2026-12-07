<?php

namespace App\Http\Controllers;

use App\Models\Nota;
use App\Models\Barang;
use App\Models\Servis;
use App\Models\NotaItem;
use App\Models\NotaServis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NotaController extends Controller
{
    // READ - daftar semua nota
    public function index(Request $request)
    {
        $query = Nota::latest('tanggal');

        // Filter teks
        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('nama_customer', 'like', '%' . $request->search . '%')
                  ->orWhere('nomor_nota', 'like', '%' . $request->search . '%');
            });
        }

        // Filter periode cepat
        if ($request->periode) {
            match ($request->periode) {
                'hari_ini'    => $query->whereDate('tanggal', today()),
                'minggu_ini'  => $query->whereBetween('tanggal', [now()->startOfWeek(), now()->endOfWeek()]),
                'bulan_ini'   => $query->whereMonth('tanggal', now()->month)->whereYear('tanggal', now()->year),
                default       => null,
            };
        }

        // Filter range tanggal manual
        if ($request->dari) {
            $query->whereDate('tanggal', '>=', $request->dari);
        }
        if ($request->sampai) {
            $query->whereDate('tanggal', '<=', $request->sampai);
        }

        $notas = $query->paginate(15)->withQueryString();
        return view('nota.index', compact('notas'));
    }

    // CREATE - form buat nota baru
    public function create()
    {
        $barangs    = Barang::where('stok', '>', 0)->with('kategori')->get();
        $servisList = Servis::where('aktif', true)->get();
        return view('nota.create', compact('barangs', 'servisList'));
    }

    // Aturan validasi dipakai bersama oleh preview() dan store()
    private function aturanNota(): array
    {
        return [
            'nama_customer' => 'required|string|max:100',
            'no_hp'         => 'nullable|string|max:20',
            'plat_nomor'    => 'nullable|string|max:15',
            'catatan'       => 'nullable|string|max:500',
            'items'         => 'nullable|array',
            'items.*.id'    => ['nullable', Rule::exists(Barang::class, 'id')],
            'items.*.qty'   => 'nullable|integer|min:1',
            'servis_ids'    => 'nullable|array',
            'servis_ids.*'  => [Rule::exists(Servis::class, 'id')],
        ];
    }

    // PREVIEW - konfirmasi sebelum simpan
    public function preview(Request $request)
    {
        $request->validate($this->aturanNota());

        $items = [];
        foreach ($request->items ?? [] as $item) {
            if (empty($item['id']) || empty($item['qty'])) continue;
            $barang = Barang::find($item['id']);
            if (!$barang) continue;
            if ($item['qty'] > $barang->stok) {
                return back()->withInput()
                    ->with('error', "Stok {$barang->nama} tidak cukup. Tersisa {$barang->stok} {$barang->satuan}.");
            }
            $items[] = [
                'barang'   => $barang,
                'qty'      => $item['qty'],
                'subtotal' => $barang->harga_jual * $item['qty'],
            ];
        }

        $servisDipilih = collect();
        if ($request->servis_ids) {
            $servisDipilih = Servis::whereIn('id', $request->servis_ids)->get();
        }

        if (empty($items) && $servisDipilih->isEmpty()) {
            return back()->withInput()
                ->with('error', 'Nota harus berisi minimal satu barang atau servis.');
        }

        $total = collect($items)->sum('subtotal') + $servisDipilih->sum('harga');

        return view('nota.preview', compact('items', 'servisDipilih', 'total', 'request'));
    }

    // STORE - simpan nota baru + kurangi stok
    public function store(Request $request)
    {
        $request->validate($this->aturanNota());

        try {
            $nota = DB::transaction(function () use ($request) {
                $jumlahHariIni = Nota::whereDate('created_at', today())->count();
                $nomor = 'CM-' . date('Ymd') . '-' . str_pad($jumlahHariIni + 1, 3, '0', STR_PAD_LEFT);

                $nota = Nota::create([
                    'nomor_nota'    => $nomor,
                    'nama_customer' => $request->nama_customer,
                    'no_hp'         => $request->no_hp,
                    'plat_nomor'    => $request->plat_nomor,
                    'catatan'       => $request->catatan,
                    'total'         => 0,
                    'tanggal'       => now(),
                ]);

                $total  = 0;
                $adaIsi = false;

                foreach ($request->items ?? [] as $item) {
                    if (empty($item['id']) || empty($item['qty'])) continue;

                    // Kunci baris barang supaya stok nggak diubah proses lain
                    $barang = Barang::lockForUpdate()->findOrFail($item['id']);

                    if ($item['qty'] > $barang->stok) {
                        throw new \RuntimeException(
                            "Stok {$barang->nama} tidak cukup. Tersisa {$barang->stok} {$barang->satuan}."
                        );
                    }

                    $subtotal = $barang->harga_jual * $item['qty'];
                    NotaItem::create([
                        'nota_id'      => $nota->id,
                        'barang_id'    => $barang->id,
                        'nama_barang'  => $barang->nama,
                        'qty'          => $item['qty'],
                        'harga_satuan' => $barang->harga_jual,
                        'subtotal'     => $subtotal,
                    ]);
                    $barang->decrement('stok', $item['qty']);
                    $total += $subtotal;
                    $adaIsi = true;
                }

                foreach ($request->servis_ids ?? [] as $sid) {
                    $servis = Servis::find($sid);
                    if (!$servis) continue;
                    NotaServis::create([
                        'nota_id'     => $nota->id,
                        'servis_id'   => $servis->id,
                        'nama_servis' => $servis->nama,
                        'harga'       => $servis->harga,
                    ]);
                    $total += $servis->harga;
                    $adaIsi = true;
                }

                if (!$adaIsi) {
                    throw new \RuntimeException('Nota harus berisi minimal satu barang atau servis.');
                }

                $nota->update(['total' => $total]);

                return $nota; // dikembalikan lewat transaksi, nggak perlu session
            });
        } catch (\RuntimeException $e) {
            // Transaksi otomatis rollback: nota setengah jadi nggak tersimpan
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('nota.show', $nota)
            ->with('success', 'Nota berhasil disimpan! Stok barang sudah dikurangi.');
    }

    // READ - detail satu nota
    public function show(Nota $nota)
    {
        $nota->load('items.barang', 'servisList.servis');
        return view('nota.show', compact('nota'));
    }

    // CETAK - halaman print
    public function cetak(Nota $nota)
    {
        $nota->load('items.barang', 'servisList.servis');
        return view('nota.cetak', compact('nota'));
    }

    // VOID - tandai nota sebagai void + kembalikan stok
    public function void(Nota $nota)
    {
        $berhasil = DB::transaction(function () use ($nota) {
            // Ambil ulang sambil dikunci, lalu cek status TERBARU
            $nota = Nota::with('items.barang')->lockForUpdate()->find($nota->id);

            if ($nota->is_void) {
                return false;
            }

            // Kembalikan stok barang (hanya jika barang belum dihapus)
            foreach ($nota->items as $item) {
                if ($item->barang) {
                    $item->barang->increment('stok', $item->qty);
                }
            }

            $nota->update([
                'is_void'   => true,
                'voided_at' => now(),
            ]);

            return true;
        });

        if (!$berhasil) {
            return back()->with('error', 'Nota ' . $nota->nomor_nota . ' sudah di-void sebelumnya.');
        }

        return back()->with('success', 'Nota ' . $nota->nomor_nota . ' berhasil di-void. Stok barang sudah dikembalikan.');
    }
}