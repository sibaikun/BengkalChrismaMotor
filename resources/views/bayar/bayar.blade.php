<button id="tombol-bayar">Bayar Sekarang</button>

<script src="https://app.sandbox.midtrans.com/snap/snap.js"
        data-client-key="{{ config('services.midtrans.client_key') }}"></script>
<script>
    document.getElementById('tombol-bayar').addEventListener('click', function () {
        snap.pay('{{ $bayar->snap_token }}', {
            onSuccess: () => window.location.href = '{{ route('bayar.selesai', $bayar) }}',
            onPending: () => window.location.href = '{{ route('bayar.selesai', $bayar) }}',
        });
    });
</script>