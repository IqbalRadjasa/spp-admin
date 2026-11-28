@php

    $months = $monthlyIncome
        ->pluck('month')
        ->map(fn($month) => \Carbon\Carbon::create()->month($month)->translatedFormat('F'));

    $totals = $monthlyIncome->pluck('total');

@endphp

<x-app-layout>
    <div class="py-6 space-y-4">
        <div class="flex items-center pb-6 justify-between">
            <h1 class="font-bold text-2xl uppercase">Dashboard</h1>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <x-widget title="Total Siswa" :value="$totalStudents" icon="ri-graduation-cap-line" />
            <x-widget title="Tagihan yang Belum Dibayar" :value="$unpaidBills" icon="ri-file-warning-line" />
            <x-widget title="Pembayaran Bulain ini" :value="$paymentThisMonth" icon="ri-wallet-3-line" />
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <x-widget title="Penghasilan Bulan Ini" :value="'Rp ' . shortNumber($incomeThisMonth)" icon="ri-cash-line" />
            <x-widget title="Tagihan yang Meningkat" :value="$escalatedBills" icon="ri-alarm-warning-line" />
        </div>

        <div class="bg-white overflow-hidden shadow-md rounded-xl">
            <div class="p-6">
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-10">
                    <div class="rounded-xl shadow-sm">
                        <h2 class="font-bold text-lg">Tagihan yang Sudah Dibayar & Belum Dibayar</h2>
                        <div id="bill-status-chart"></div>
                    </div>
                    <div class="rounded-xl shadow-sm">
                        <h2 class="font-bold text-lg">Distribusi Metode Pembayaran</h2>
                        <div id="payment-method-chart"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white overflow-hidden shadow-md rounded-xl">
            <div class="p-6">
                <h2 class="font-bold text-lg">Penghasilan Bulanan</h2>
                <div id="monthly-income-chart"></div>
            </div>
        </div>

        <div class="bg-white overflow-hidden shadow-md rounded-xl">
            <div class="p-6">
                <div class="flex items-center justify-between mb-4">

                    <h2 class="font-semibold text-lg">
                        Pembayaran Terbaru
                    </h2>

                </div>

                <x-table :headers="['Kode Transaksi', 'Siswa', 'Metode', 'Nominal', 'Tanggal Bayar']" :empty="$recentPayments->isEmpty()">
                    @foreach ($recentPayments as $payment)
                        <x-table.tr>
                            <x-table.td class="text-[#597928] font-bold">
                                {{ $payment->payment_code }}
                            </x-table.td>

                            <x-table.td>
                                <x-table.code-pill>{{ $payment->bill->student->name }}</x-table.code-pill>
                            </x-table.td>

                            <x-table.td>
                                <x-table.code-pill>{{ $payment->paymentMethod->name }}</x-table.code-pill>
                            </x-table.td>

                            <x-table.td>
                                {{ rupiah($payment->amount_paid) }}
                            </x-table.td>

                            <x-table.td>
                                {{ \Carbon\Carbon::parse($payment->paid_at)->format('d M Y, H:i') }}
                            </x-table.td>
                        </x-table.tr>
                    @endforeach
                </x-table>
            </div>
        </div>

        <script>
            window.dashboardChartData = {

                months: @json($months),

                totals: @json($totals)

            };

            window.billStatusChartData = {

                paid: @json($paidBills),

                unpaid: @json($unpaidBills)

            };

            window.paymentMethodChartData = {

                labels: @json($paymentMethodLabels),

                totals: @json($paymentMethodTotals)

            };
        </script>
</x-app-layout>
