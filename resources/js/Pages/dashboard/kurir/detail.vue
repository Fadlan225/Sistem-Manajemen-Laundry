<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/dashboard.vue';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import QrcodeVue from 'qrcode.vue';
import RealtimeRouteMap from '@/Components/RealtimeRouteMap.vue';

const props = defineProps({
    auth: Object,
    order: {
        type: Object,
        required: true
    }
});

const steps = computed(() => {
    let s = ['Dibuat', 'Antri'];
    if (props.order.hasPickup) s.push('Dijemput');
    s.push('Diproses', 'Selesai');
    if (props.order.hasDelivery) s.push('Diantar');
    s.push('Diterima');
    return s;
});

function getStepIndex() {
    const status = props.order.dbStatus;
    if (status === 'dibatalkan') return 0;

    const statusToLabel = {
        'dibuat': 'Dibuat',
        'antri': 'Antri',
        'dijemput': 'Dijemput',
        'diproses': 'Diproses',
        'selesai': 'Selesai',
        'diantar': 'Diantar',
        'diterima': 'Diterima'
    };

    const label = statusToLabel[status];
    const idx = steps.value.indexOf(label);
    return idx === -1 ? (status === 'diterima' ? steps.value.length - 1 : 0) : idx;
}

function formatRupiah(val) {
    if (val === null || val === undefined || isNaN(val)) return 'Rp0';
    const num = typeof val === 'string' ? parseFloat(val) : val;
    if (isNaN(num) || !num) return 'Rp0';
    return 'Rp' + new Intl.NumberFormat('id-ID').format(num);
}

const estimatedKG = computed(() => {
    if (!props.order.isKg || props.order.isCalculated || !props.order.estimated_weight) return { min: 0, max: 0 };
    const key = props.order.estimated_weight;
    // Map existing string ranges to min/max
    const minMap = { '<3': 1, '3-5': 3, '5-10': 5, '>10': 10, 'kurang_dari_3': 1, '3_sampai_5': 3, '5_sampai_10': 5, 'lebih_dari_10': 10 };
    const maxMap = { '<3': 3, '3-5': 5, '5-10': 10, '>10': 15, 'kurang_dari_3': 3, '3_sampai_5': 5, '5_sampai_10': 10, 'lebih_dari_10': 15 };
    return {
        min: minMap[key] || 0,
        max: maxMap[key] || 0
    };
});

const estimatedServiceCostText = computed(() => {
    if (!props.order.isKg || props.order.isCalculated) return formatRupiah(props.order.price);
    const minCost = props.order.service_price * estimatedKG.value.min;
    const maxCost = props.order.service_price * estimatedKG.value.max;
    return `${formatRupiah(minCost)} - ${formatRupiah(maxCost)}`;
});

const estimatedTotalCostText = computed(() => {
    if (!props.order.isKg || props.order.isCalculated) return formatRupiah(props.order.total);
    const minTot = (props.order.service_price * estimatedKG.value.min) + props.order.fee;
    const maxTot = (props.order.service_price * estimatedKG.value.max) + props.order.fee;
    return `${formatRupiah(minTot)} - ${formatRupiah(maxTot)}`;
});

const waLink = computed(() => {
    if (!props.order.customerPhone || props.order.customerPhone === '-') return null;
    let formatted = props.order.customerPhone.replace(/\D/g, '');
    if (formatted.startsWith('0')) formatted = '62' + formatted.substring(1);
    return `https://wa.me/${formatted}`;
});

const isCopied = ref(false);
function copyInvoice() {
    navigator.clipboard.writeText(props.order.invoice).then(() => {
        isCopied.value = true;
        setTimeout(() => isCopied.value = false, 2000);
    });
}

function downloadQR() {
    const canvas = document.querySelector('#invoiceQR canvas');
    if (canvas) {
        const url = canvas.toDataURL('image/png');
        const link = document.createElement('a');
        link.href = url;
        link.download = `QR-${props.order.invoice}.png`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

const goBack = () => {
    router.visit(route('kurir.dashboard'));
};

</script>

<template>
    <Head title="Detail Pesanan - Kurir" />

    <DashboardLayout title="Detail Pesanan">
        <div class="relative -mx-4 sm:-mx-8 -mt-8 mb-8 overflow-hidden">
            <!-- Header Background like Customer View -->
            <div class="bg-[#E30613] pt-20 pb-24 relative overflow-hidden">
                <!-- Back Button -->
                <button
                    @click="goBack"
                    class="absolute top-10 left-6 w-10 h-10 bg-white/10 hover:bg-white/20 text-white rounded-full flex items-center justify-center transition-all z-30 backdrop-blur-sm border border-white/20 shadow-lg active:scale-95"
                >
                    <i class="fas fa-arrow-left"></i>
                </button>

                <div class="absolute inset-0 opacity-20 pointer-events-none z-0">
                    <div class="absolute top-10 left-10 w-12 h-12 bg-white rounded-full opacity-50"></div>
                    <div class="absolute top-20 right-1/4 w-8 h-8 bg-white rounded-full opacity-50"></div>
                    <div class="absolute bottom-10 right-10 w-24 h-24 bg-white rounded-full opacity-30"></div>
                </div>

                <div class="relative z-10 max-w-2xl mx-auto px-6 text-center text-white">
                    <h1 class="text-2xl font-black mb-1 uppercase tracking-tight">Detail Tugas</h1>
                    <p class="text-[10px] opacity-80 font-black tracking-[0.2em] uppercase">{{ order.invoice }}</p>
                </div>

                <!-- Curved Bottom Waves -->
                <div class="absolute bottom-0 left-0 w-full z-10 leading-none pointer-events-none">
                    <svg class="block w-full h-12 sm:h-16" preserveAspectRatio="none" viewBox="0 0 1440 320" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path class="fill-[#FFE800]" d="M0,128L80,144C160,160,320,192,480,197.3C640,203,800,181,960,154.7C1120,128,1280,96,1360,80L1440,64L1440,320L1360,320C1280,320,1120,320,960,320C800,320,640,320,480,320C320,320,160,320,80,320L0,320Z"></path>
                    </svg>
                    <svg class="absolute bottom-0 left-0 w-full h-8 sm:h-10" preserveAspectRatio="none" viewBox="0 0 1440 320" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path class="fill-white" d="M0,64L80,90.7C160,117,320,171,480,186.7C640,203,800,181,960,154.7C1120,128,1280,96,1360,80L1440,64L1440,320L1360,320C1280,320,1120,320,960,320C800,320,640,320,480,320C320,320,160,320,80,320L0,320Z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="max-w-2xl mx-auto pb-32 lg:pb-12 space-y-6 px-0">
            <!-- Stepper Design -->
            <div class="px-2 sm:px-4 mb-8 relative z-20">
                <div class="flex items-center justify-between relative">
                    <div class="absolute top-3.5 sm:top-4 left-0 right-0 h-0.5 bg-gray-200 -z-0 mx-4 sm:mx-10">
                        <div class="h-full bg-[#E30613] transition-all duration-500 ease-in-out"
                            :style="{ width: `${Math.min(100, (getStepIndex() / (steps.length - 1)) * 100)}%` }"></div>
                    </div>

                    <div v-for="(step, index) in steps" :key="index" class="relative z-10 flex flex-col items-center">
                        <div class="w-7 h-7 sm:w-9 sm:h-9 rounded-full flex items-center justify-center text-[10px] sm:text-xs font-black transition-all duration-500 border-2"
                            :class="[
                                (getStepIndex() === index && order.dbStatus !== 'diterima') ? 'bg-white border-[#E30613] text-[#E30613] scale-110 shadow-lg' :
                                (getStepIndex() > index || (getStepIndex() === index && order.dbStatus === 'diterima')) ? 'bg-[#E30613] border-[#E30613] text-white' :
                                'bg-gray-100 border-gray-200 text-gray-400'
                            ]">
                            <i v-if="getStepIndex() > index || (getStepIndex() === index && order.dbStatus === 'diterima')" class="fas fa-check text-[8px] sm:text-[10px]"></i>
                            <span v-else>{{ index + 1 }}</span>
                        </div>
                        <span class="text-[7px] sm:text-[9px] font-black mt-1.5 sm:mt-2 uppercase tracking-tighter text-center max-w-[40px] sm:max-w-[60px] leading-none transition-colors duration-300"
                            :class="getStepIndex() >= index ? 'text-[#E30613]' : 'text-gray-400'">
                            {{ step }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Status Badge Section -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col items-center justify-center gap-3">
                <div v-if="order.dbStatus === 'pending'" class="flex items-center gap-2 bg-blue-50 text-blue-600 font-black py-2 px-5 rounded-full border border-blue-100 text-[10px] uppercase tracking-[0.15em]">
                    <i class="fas fa-info-circle"></i> Menunggu Penjemputan Anda
                </div>
                <div v-else-if="order.dbStatus === 'dijemput'" class="flex items-center gap-2 bg-emerald-50 text-emerald-600 font-black py-2 px-5 rounded-full border border-emerald-100 text-[10px] uppercase tracking-[0.15em]">
                    <i class="fas fa-motorcycle animate-pulse"></i> Anda Sedang Menjemput
                </div>
                <div v-else-if="order.dbStatus === 'diproses'" class="flex items-center gap-2 bg-blue-50 text-blue-600 font-black py-2 px-5 rounded-full border border-blue-100 text-[10px] uppercase tracking-[0.15em]">
                    <i class="fas fa-tshirt animate-bounce"></i> Pakaian Sedang Diproses
                </div>
                <div v-else-if="order.dbStatus === 'selesai' && order.paymentStatus === 'PAID'" class="flex items-center gap-2 bg-emerald-50 text-emerald-600 font-black py-2 px-5 rounded-full border border-emerald-100 text-[10px] uppercase tracking-[0.15em]">
                    <i class="fas fa-box"></i> Siap Anda Antar
                </div>
                <div v-else-if="order.dbStatus === 'diantar'" class="flex items-center gap-2 bg-purple-50 text-purple-600 font-black py-2 px-5 rounded-full border border-purple-100 text-[10px] uppercase tracking-[0.15em]">
                    <i class="fas fa-motorcycle animate-pulse"></i> Anda Sedang Mengantar
                </div>
                <div v-else-if="order.dbStatus === 'diterima'" class="flex items-center gap-2 bg-[#E30613]/10 text-[#E30613] font-black py-2 px-5 rounded-full border border-[#E30613]/20 text-[10px] uppercase tracking-[0.15em]">
                    <i class="fas fa-check-double"></i> Tugas Telah Selesai
                </div>
            </div>

            <!-- Route Map Section (Courier Specific) -->
            <section v-if="order.customer_lat && order.customer_lng && ['dijemput','diantar'].includes(order.dbStatus)"
                class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-5 flex items-center gap-3 border-b border-gray-50">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-500 flex items-center justify-center border border-blue-100">
                        <i class="fas fa-route"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-gray-900 tracking-tight uppercase">Navigasi Rute</h2>
                        <p class="text-[10px] text-gray-400 font-bold uppercase tracking-widest">Rute menuju lokasi pelanggan</p>
                    </div>
                </div>
                <div class="p-4">
                    <RealtimeRouteMap
                        :courier-lat="order.courier_lat"
                        :courier-lng="order.courier_lng"
                        :customer-lat="order.customer_lat"
                        :customer-lng="order.customer_lng"
                        :order-id="order.dbId"
                        :delivery-id="order.active_delivery_id"
                        :is-courier="true"
                        height="350px"
                    />
                    <div class="mt-4 bg-blue-50/50 border border-blue-100 rounded-xl p-3 flex items-center gap-3 text-blue-700 text-[10px] font-bold">
                        <i class="fas fa-satellite-dish animate-pulse"></i>
                        <span>Lokasi Anda dikirim otomatis setiap beberapa detik.</span>
                    </div>
                </div>
            </section>

            <!-- Order Detail Card -->
            <section class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-6 border-b border-gray-50 bg-gray-50/30 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div class="w-14 h-14 bg-[#E30613] text-white rounded-2xl shadow-lg shadow-red-500/20 flex items-center justify-center text-2xl shrink-0">
                            <i class="fas fa-tshirt"></i>
                        </div>
                        <div>
                            <h2 class="font-black text-gray-900 text-base tracking-tight uppercase">{{ order.service }}</h2>
                            <p v-if="order.isKg && !order.isCalculated" class="text-[10px] text-blue-600 font-black uppercase tracking-widest mt-1">
                                <i class="fas fa-weight-hanging mr-1"></i> Perlu Penimbangan
                            </p>
                            <p v-else-if="order.isKg && order.isCalculated" class="text-[10px] text-emerald-600 font-black uppercase tracking-widest mt-1">
                                <i class="fas fa-check mr-1"></i> Sudah Ditimbang ({{ order.items_qty }} KG)
                            </p>
                            <p v-else class="text-[10px] text-primary font-black uppercase tracking-widest mt-1">
                                <i class="fas fa-box mr-1"></i> Per Satuan ({{ order.items_qty }} Item)
                            </p>
                        </div>
                    </div>

                    <a v-if="waLink" :href="waLink" target="_blank"
                       class="shrink-0 flex items-center justify-center gap-2 px-6 py-3 rounded-xl font-black text-white text-[11px] uppercase tracking-widest bg-emerald-500 hover:bg-emerald-600 transition-all shadow-md active:scale-95">
                        <i class="fa-brands fa-whatsapp text-lg"></i>
                        Hubungi Pelanggan
                    </a>
                </div>

                <div class="p-6 space-y-5">
                    <!-- Customer Info -->
                    <div class="flex gap-4 items-start border-b border-gray-50 pb-5">
                        <div class="w-10 h-10 rounded-xl bg-gray-50 flex items-center justify-center shrink-0 border border-gray-100">
                            <i class="fas fa-user text-gray-400 text-sm"></i>
                        </div>
                        <div class="flex-1">
                            <span class="font-black text-gray-400 text-[10px] uppercase tracking-[0.2em] block mb-1.5">Informasi Pelanggan</span>
                            <span class="font-black text-gray-900 block text-sm uppercase tracking-tight">{{ order.customerName }}</span>
                            <span class="font-bold text-gray-500 block mt-0.5 text-xs font-mono">{{ order.customerPhone }}</span>
                        </div>
                    </div>

                    <!-- Pickup Address -->
                    <div v-if="order.pickup_address" class="flex gap-4 items-start border-b border-gray-50 pb-5">
                        <div class="w-10 h-10 rounded-xl bg-gray-50 flex items-center justify-center shrink-0 border border-gray-100">
                            <i class="fas fa-map-marker-alt text-gray-400 text-sm"></i>
                        </div>
                        <div class="flex-1">
                            <span class="font-black text-gray-400 text-[10px] uppercase tracking-[0.2em] block mb-1.5">Lokasi Pelanggan</span>
                            <span class="font-bold text-gray-700 block leading-relaxed text-xs">{{ order.pickup_address }}</span>
                        </div>
                    </div>

                    <!-- Pickup Time -->
                    <div class="flex gap-4 items-start border-b border-gray-50 pb-5">
                        <div class="w-10 h-10 rounded-xl bg-gray-50 flex items-center justify-center shrink-0 border border-gray-100">
                            <i class="fas fa-calendar-alt text-gray-400 text-sm"></i>
                        </div>
                        <div class="flex-1">
                            <span class="font-black text-gray-400 text-[10px] uppercase tracking-[0.2em] block mb-1.5">Jadwal Penjemputan</span>
                            <span class="font-bold text-gray-700 block text-xs uppercase tracking-tight">{{ order.pickup_date_text || order.date }}</span>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div v-if="order.laundry_notes" class="flex gap-4 items-start border-b border-gray-50 pb-5">
                        <div class="w-10 h-10 rounded-xl bg-gray-50 flex items-center justify-center shrink-0 border border-gray-100">
                            <i class="fas fa-comment-dots text-gray-400 text-sm"></i>
                        </div>
                        <div class="flex-1">
                            <span class="font-black text-gray-400 text-[10px] uppercase tracking-[0.2em] block mb-1.5">Catatan Pesanan</span>
                            <span class="font-bold text-gray-600 block leading-relaxed text-xs italic">"{{ order.laundry_notes }}"</span>
                        </div>
                    </div>

                    <!-- Invoice & QR -->
                    <div class="bg-gray-50/50 p-6 rounded-2xl border border-gray-100 flex flex-col items-center justify-center space-y-4">
                        <div class="relative group">
                            <div class="p-3 bg-white rounded-2xl shadow-sm border border-gray-200 transition-all group-hover:shadow-md">
                                <QrcodeVue :value="order.invoice" :size="120" level="H" />
                            </div>
                            <button @click="downloadQR"
                                class="absolute -top-2 -right-2 w-9 h-9 bg-white border border-gray-200 rounded-full flex items-center justify-center text-gray-400 hover:text-[#E30613] hover:border-[#E30613] shadow-sm transition-all active:scale-90">
                                <i class="fas fa-download text-xs"></i>
                            </button>
                        </div>
                        <div class="text-center">
                            <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1">Nomor Resi / Invoice</p>
                            <div class="flex items-center justify-center gap-2">
                                <code class="text-sm font-black text-gray-900 tracking-tight">{{ order.invoice }}</code>
                                <button @click="copyInvoice"
                                    :class="[isCopied ? 'text-emerald-500' : 'text-gray-400 hover:text-[#E30613]', 'transition-colors p-1']">
                                    <i :class="isCopied ? 'fas fa-check' : 'far fa-copy text-[10px]'"></i>
                                </button>
                            </div>
                        </div>
                        <!-- Hidden QR for Download -->
                        <div class="hidden" id="invoiceQR">
                            <QrcodeVue :value="order.invoice" :size="500" level="H" />
                        </div>
                    </div>

                    <!-- Rincian Biaya -->
                    <div class="mt-6 pt-5 border-t-2 border-dashed border-gray-200 space-y-4">
                        <h3 class="text-[10px] font-black uppercase text-gray-400 tracking-[0.2em] mb-4">Estimasi Tagihan Pelanggan</h3>

                        <div class="flex justify-between items-center text-xs font-bold">
                            <span class="text-gray-500 uppercase tracking-tighter">Biaya Layanan</span>
                            <span class="text-gray-900">{{ estimatedServiceCostText }}</span>
                        </div>

                        <div class="flex justify-between items-center text-xs font-bold pt-1">
                            <span class="text-gray-500 uppercase tracking-tighter">Biaya Pengiriman</span>
                            <span class="text-gray-900">{{ formatRupiah(order.fee) }}</span>
                        </div>

                        <!-- Total Biaya -->
                        <div class="flex justify-between items-end pt-5 mt-2 border-t border-gray-100">
                            <div>
                                <span class="block text-[10px] font-black text-gray-400 uppercase tracking-widest">Total Biaya</span>
                                <span v-if="order.isKg && !order.isCalculated" class="text-[8px] text-blue-500 font-black uppercase tracking-tighter leading-none italic">* Masih Estimasi</span>
                            </div>
                            <span class="text-2xl font-black text-[#E30613] tracking-tighter leading-none">{{ estimatedTotalCostText }}</span>
                        </div>

                        <div class="flex justify-between items-center text-xs font-bold pt-3 border-t border-gray-50">
                            <span class="text-gray-500 uppercase tracking-tighter text-[9px]">Status Pembayaran</span>
                            <span class="px-3 py-1 rounded-full text-[9px] font-black uppercase tracking-widest border"
                                :class="order.paymentStatus === 'PAID' ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-red-50 text-red-600 border-red-100'">
                                {{ order.paymentStatus === 'PAID' ? 'LUNAS (' + order.paymentMethod + ')' : 'BELUM BAYAR' }}
                            </span>
                        </div>
                    </div>

                    <!-- Courier Action Note -->
                    <div v-if="order.isKg && !order.isCalculated" class="bg-blue-50/50 border border-blue-100 rounded-xl p-4 mt-4 flex gap-3 text-blue-700 text-[11px] items-start shadow-sm">
                        <i class="fas fa-lightbulb mt-0.5 text-base"></i>
                        <p class="leading-relaxed font-bold italic">Ingat: Pastikan timbang laundry saat penjemputan dan perbarui berat aktual di sistem.</p>
                    </div>
                </div>
            </section>
        </div>
    </DashboardLayout>
</template>
