<script setup>
import { Head, router, useForm, Link } from '@inertiajs/vue3';
import { ref, watch, computed } from 'vue';
import DashboardLayout from '@/Layouts/dashboard.vue';
import RealtimeRouteMap from '@/Components/RealtimeRouteMap.vue';

const props = defineProps({
    deliveries: Object,
    stats: Object,
    filters: Object,
});

const searchStr = ref(props.filters.search || '');
const dateFilter = ref(props.filters.date || '');

const tabs = computed(() => [
    { id: 'semua', name: 'Semua', count: props.stats.semua, active: props.filters.tab === 'semua' },
    { id: 'belum-selesai', name: 'Belum Selesai', count: props.stats.belum_selesai, active: props.filters.tab === 'belum-selesai' },
    { id: 'sudah-dijemput', name: 'Sudah di Jemput', count: props.stats.sudah_dijemput, active: props.filters.tab === 'sudah-dijemput' },
    { id: 'sudah-diantar', name: 'Sudah di Antar', count: props.stats.sudah_diantar, active: props.filters.tab === 'sudah-diantar' },
]);

// Custom debounce function
const debounce = (cb, delay) => {
    let timeout;
    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => cb(...args), delay);
    };
};

watch(searchStr, debounce((value) => {
    router.get(route('kurir.dashboard'), {
        tab: props.filters.tab,
        search: value,
        date: dateFilter.value
    }, { preserveState: true, preserveScroll: true, replace: true });
}, 300));

watch(dateFilter, (value) => {
    router.get(route('kurir.dashboard'), {
        tab: props.filters.tab,
        search: searchStr.value,
        date: value
    }, { preserveState: true, preserveScroll: true, replace: true });
});

const selectTab = (tabId) => {
    router.get(route('kurir.dashboard'), { tab: tabId, search: searchStr.value, date: dateFilter.value }, { preserveState: true, preserveScroll: true });
};


// Modal Selesai
const showCompleteModal = ref(false);
const selectedDeliveryForComplete = ref(null);
const imagePreviewUrl = ref(null);

const routeMapRef = ref(null);
const currentDistance = ref(null);
const isSimulating = ref(false);

const handleDistanceUpdate = (dist) => {
    currentDistance.value = dist;
};

const simulateArrival = async () => {
    if (!routeMapRef.value) return;
    isSimulating.value = true;
    try {
        await routeMapRef.value.simulateArrival();
        // Since simulateArrival triggers onCourierMoved, the distance will update automatically
    } finally {
        isSimulating.value = false;
    }
};

const completeForm = useForm({
    kg: '',
    notes: '',
    proof_image: null,
});

const openCompleteModal = (delivery) => {
    selectedDeliveryForComplete.value = delivery;
    completeForm.reset();
    completeForm.notes = delivery.notes || '';
    imagePreviewUrl.value = delivery.proof_image ? delivery.proof_image : null;
    showCompleteModal.value = true;
};

const handleProofImageChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        completeForm.proof_image = file;
        imagePreviewUrl.value = URL.createObjectURL(file);
    }
};

const submitCompleteForm = () => {
    completeForm.transform((data) => ({
        ...data,
        _method: 'PUT',
    })).post(route('kurir.deliveries.selesai', selectedDeliveryForComplete.value.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            showCompleteModal.value = false;
            completeForm.reset();
            closeTracking(); // Return to dashboard after completion
        }
    });
};

const activeDelivery = ref(null);
const isSheetCollapsed = ref(false);

const selectDelivery = (delivery) => {
    if (delivery.status === 'selesai') {
        router.get(route('kurir.detail', delivery.order_db_id));
        return;
    }
    activeDelivery.value = delivery;
    isSheetCollapsed.value = false;
};

const closeTracking = () => {
    activeDelivery.value = null;
    isSheetCollapsed.value = false;
};

const toggleSheet = () => {
    isSheetCollapsed.value = !isSheetCollapsed.value;
};

function highlight(text, query) {
    if (!query || !text) return text;
    const escaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const regex = new RegExp(`(${escaped})`, 'gi');
    return String(text).replace(regex, '<mark class="bg-yellow-200 text-yellow-900 rounded px-0.5">$1</mark>');
}
</script>

<template>
    <Head title="Manajemen Tugas - Kurir" />
    <DashboardLayout title="Tugas Saya">
        <div class="bg-slate-50 min-h-screen relative overflow-x-hidden font-sans antialiased text-slate-900">

            <!-- MODE 1: ACTIVE TRACKING -->
            <transition enter-active-class="transition duration-400 ease-out" enter-from-class="translate-x-full" enter-to-class="translate-x-0" leave-active-class="transition duration-300 ease-in" leave-from-class="translate-x-0" leave-to-class="translate-x-full">
                <div v-if="activeDelivery" class="fixed inset-0 z-50 bg-white lg:bg-slate-50 flex flex-col lg:grid lg:grid-cols-[1fr,400px]">

                    <!-- LEFT/TOP: MAP AREA -->
                    <div class="relative flex-1 bg-slate-200 overflow-hidden shrink-0">
                        <div v-if="activeDelivery.lat && activeDelivery.lng" class="absolute inset-0">
                            <RealtimeRouteMap
                                ref="routeMapRef"
                                @distance="handleDistanceUpdate"
                                :order-id="activeDelivery.order_db_id"
                                :delivery-id="activeDelivery.id"
                                :customer-lat="activeDelivery.lat"
                                :customer-lng="activeDelivery.lng"
                                :is-courier="true"
                                height="100%"
                            />
                        </div>
                        <div v-else class="absolute inset-0 flex flex-col items-center justify-center bg-slate-200 p-10 text-center">
                            <i class="fa-solid fa-map-location-dot text-3xl text-slate-400 mb-3"></i>
                            <p class="text-[10px] font-bold uppercase text-slate-500 tracking-widest">Koordinat tidak tersedia</p>
                            <p class="text-[10px] text-slate-400 mt-1 max-w-[200px] mx-auto">{{ activeDelivery.address }}</p>
                        </div>

                        <!-- Floating Controls -->
                        <div class="absolute top-5 left-5 right-5 flex justify-between items-start z-[1000]">
                            <button @click="closeTracking" class="w-10 h-10 bg-white rounded-xl shadow-md flex items-center justify-center text-slate-600 border border-slate-100 hover:bg-slate-50 active:scale-95 transition-all">
                                <i class="fa-solid fa-chevron-left text-sm"></i>
                            </button>
                            <div class="flex flex-col gap-2">
                                <a :href="`tel:${activeDelivery.phone}`" class="bg-white text-slate-900 px-4 py-2.5 rounded-xl shadow-md border border-slate-100 flex items-center gap-2.5 active:scale-95 transition-all font-bold text-[10px] tracking-wider">
                                    <i class="fa-solid fa-phone text-rose-500"></i> HUBUNGI
                                </a>
                                <a :href="`https://www.google.com/maps/dir/?api=1&destination=${activeDelivery.lat},${activeDelivery.lng}`" target="_blank"
                                    class="w-12 h-12 bg-primary text-white rounded-xl shadow-lg flex items-center justify-center active:scale-90 transition-all border-2 border-white self-end">
                                    <i class="fa-solid fa-location-arrow text-base"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Mini Navigation Helper -->
                        <div v-if="!isSheetCollapsed" class="absolute bottom-10 lg:bottom-5 left-5 right-5 lg:left-auto lg:right-5 lg:w-64 bg-white/95 backdrop-blur-md p-3.5 rounded-2xl shadow-xl border border-slate-100 z-[1000] hidden md:flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-route"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="text-[8px] font-bold uppercase text-slate-400 tracking-widest mb-0.5">Tujuan Berikutnya</p>
                                <p class="text-[10px] font-bold text-slate-800 uppercase truncate">{{ activeDelivery.name }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT/BOTTOM: INFO SHEET -->
                    <div class="relative z-[1100] bg-white lg:h-screen shadow-[0_-10px_30px_rgba(0,0,0,0.08)] lg:shadow-[-5px_0_20px_rgba(0,0,0,0.05)] transition-all duration-400 ease-in-out flex flex-col"
                         :class="[isSheetCollapsed ? 'h-[80px] mt-0' : 'h-[60vh] -mt-8 lg:mt-0 lg:h-full lg:rounded-none rounded-t-[24px]']">

                        <!-- Collapsible Handle Bar -->
                        <div @click="toggleSheet" class="w-full flex flex-col items-center pt-3 pb-3 cursor-pointer group active:bg-slate-50 transition-colors lg:hidden">
                            <div class="w-10 h-1 bg-slate-200 rounded-full group-hover:bg-slate-300 transition-colors mb-1.5"></div>
                            <p class="text-[8px] font-bold uppercase tracking-widest text-slate-400 opacity-70">
                                {{ isSheetCollapsed ? 'Detail Pesanan' : 'Sembunyikan' }}
                            </p>
                        </div>

                        <!-- Sheet Content -->
                        <div class="flex-1 overflow-y-auto px-6 lg:px-8 pb-8 space-y-8 detail-scroll" :class="{'opacity-0 pointer-events-none lg:opacity-100 lg:pointer-events-auto': isSheetCollapsed}">
                            <div class="flex items-start justify-between border-b border-slate-50 pb-5">
                                <div>
                                    <div class="flex items-center gap-2 mb-1.5">
                                        <span class="text-[9px] font-bold tracking-widest text-primary bg-primary/5 px-2 py-0.5 rounded border border-primary/10">{{ activeDelivery.invoice }}</span>
                                        <span class="text-[9px] font-bold text-slate-400 uppercase tracking-widest">{{ activeDelivery.type }}</span>
                                    </div>
                                    <h3 class="text-xl font-bold text-slate-900 uppercase tracking-tight">{{ activeDelivery.type === 'pickup' ? 'Penjemputan' : 'Pengantaran' }}</h3>
                                </div>
                                <div class="text-right">
                                    <p class="text-[8px] font-bold uppercase tracking-widest text-slate-400 mb-0.5">Jadwal</p>
                                    <p class="text-xs font-bold text-slate-900">{{ activeDelivery.time }}</p>
                                </div>
                            </div>

                            <div class="space-y-4">
                                <div class="flex items-start gap-4 p-4 rounded-xl bg-slate-50 border border-slate-100">
                                    <div class="w-10 h-10 rounded-lg bg-white shadow-sm flex items-center justify-center text-primary shrink-0 border border-slate-100">
                                        <i class="fa-solid fa-user text-sm"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[8px] font-bold uppercase tracking-widest text-slate-400 mb-0.5">Pelanggan</p>
                                        <h4 class="text-sm font-bold text-slate-800 uppercase">{{ activeDelivery.name }}</h4>
                                        <p class="text-xs font-medium text-slate-500">{{ activeDelivery.phone }}</p>
                                    </div>
                                </div>

                                <div class="flex items-start gap-4 p-4 rounded-xl bg-slate-50 border border-slate-100">
                                    <div class="w-10 h-10 rounded-lg bg-white shadow-sm flex items-center justify-center text-rose-500 shrink-0 border border-slate-100">
                                        <i class="fa-solid fa-map-pin text-sm"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[8px] font-bold uppercase tracking-widest text-slate-400 mb-0.5">Lokasi</p>
                                        <p class="text-xs font-medium text-slate-700 leading-relaxed">{{ activeDelivery.address }}</p>
                                    </div>
                                </div>

                                <div class="flex items-start gap-4 p-4 rounded-xl bg-slate-50 border border-slate-100">
                                    <div class="w-10 h-10 rounded-lg bg-white shadow-sm flex items-center justify-center text-amber-500 shrink-0 border border-slate-100">
                                        <i class="fa-solid fa-shirt text-sm"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[8px] font-bold uppercase tracking-widest text-slate-400 mb-0.5">Layanan</p>
                                        <h4 class="text-xs font-bold text-slate-800 uppercase">{{ activeDelivery.service_name }}</h4>
                                    </div>
                                </div>
                            </div>

                            <!-- Final Actions -->
                            <div class="pt-4 flex flex-col gap-3 sticky bottom-0 bg-white pb-4">
                                <button @click="simulateArrival" :disabled="isSimulating"
                                    class="w-full py-2.5 bg-blue-50 border border-blue-200 text-blue-600 text-[10px] font-bold uppercase tracking-wider rounded-xl text-center hover:bg-blue-100 transition-all active:scale-95 disabled:opacity-50 flex justify-center items-center gap-2">
                                    <i v-if="isSimulating" class="fa-solid fa-spinner fa-spin"></i>
                                    <i v-else class="fa-solid fa-location-crosshairs"></i>
                                    Simulasikan Tiba di Lokasi
                                </button>

                                <div class="flex gap-3">
                                    <Link :href="route('kurir.detail', activeDelivery.order_db_id)"
                                        class="flex-1 py-3.5 bg-slate-50 border border-slate-200 text-slate-700 text-[10px] font-bold uppercase tracking-wider rounded-xl text-center hover:bg-slate-100 transition-all active:scale-95 flex items-center justify-center">
                                        Detail
                                    </Link>
                                    <button @click="openCompleteModal(activeDelivery)"
                                        :disabled="currentDistance > 100"
                                        :class="currentDistance > 100 ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-slate-900 text-white hover:bg-black active:scale-95 shadow-md'"
                                        class="flex-[1.5] py-3.5 text-[10px] font-bold uppercase tracking-widest rounded-xl transition-all flex items-center justify-center gap-2">
                                        <span>{{ currentDistance > 100 ? 'Belum Sampai' : 'Tandai Selesai' }}</span>
                                        <i class="fa-solid fa-check text-[8px]"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>

            <!-- MODE 2: DASHBOARD UTAMA -->
            <div v-if="!activeDelivery" class="max-w-6xl mx-auto px-5 lg:px-8 py-8 space-y-10 animate-in fade-in duration-500">
                <!-- Header -->
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Manajemen Tugas</h2>
                        <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mt-0.5">Status Operasional Kurir</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="text-right hidden sm:block">
                            <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">{{ $page.props.auth.user.name }}</p>
                            <p class="text-[10px] font-bold text-primary">On Duty</p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-white shadow-sm flex items-center justify-center border border-slate-100 text-slate-400">
                            <i class="fa-solid fa-user-circle text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Stats Grid -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <button v-for="tab in tabs" :key="tab.id" @click="selectTab(tab.id)"
                        class="p-4 rounded-xl border transition-all text-left relative overflow-hidden group"
                        :class="tab.active ? 'bg-white border-primary shadow-sm' : 'bg-white border-slate-100 hover:border-slate-200 shadow-sm'">
                        <div class="flex justify-between items-start mb-3">
                            <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs" :class="tab.active ? 'bg-primary text-white' : 'bg-slate-50 text-slate-400'">
                                <i class="fa-solid" :class="tab.id === 'belum-selesai' ? 'fa-hourglass-half' : tab.id === 'sudah-dijemput' ? 'fa-box-open' : 'fa-list-ul'"></i>
                            </div>
                            <span class="text-lg font-bold" :class="tab.active ? 'text-primary' : 'text-slate-400'">{{ tab.count || 0 }}</span>
                        </div>
                        <p class="text-[9px] font-bold uppercase tracking-widest" :class="tab.active ? 'text-slate-900' : 'text-slate-400'">{{ tab.name }}</p>
                    </button>
                </div>

                <!-- Search & Filters -->
                <div class="flex flex-col sm:flex-row gap-4 items-center">
                    <div class="relative w-full sm:max-w-md group">
                        <i class="fa-solid fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-300 text-xs transition-colors group-focus-within:text-primary"></i>
                        <input type="text" v-model="searchStr" placeholder="Cari invoice atau pelanggan..."
                            class="w-full bg-white border border-slate-200 rounded-xl pl-10 pr-4 py-2.5 text-sm font-medium placeholder:text-slate-300 focus:border-primary focus:ring-0 outline-none transition-all shadow-sm" />
                    </div>
                    <div class="w-full sm:w-auto">
                        <input type="date" v-model="dateFilter" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-medium text-slate-600 focus:border-primary outline-none shadow-sm" />
                    </div>
                </div>

                <!-- Task Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                    <div v-if="deliveries.data.length === 0" class="col-span-full text-center py-24 bg-white rounded-3xl border border-slate-100 border-dashed">
                        <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fa-solid fa-inbox text-xl text-slate-200"></i>
                        </div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Tidak ada tugas ditemukan</p>
                    </div>

                    <div v-for="delivery in deliveries.data" :key="delivery.id"
                        @click="selectDelivery(delivery)"
                        class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm hover:shadow-md hover:border-slate-200 transition-all duration-300 cursor-pointer group flex flex-col">

                        <div class="flex items-start justify-between mb-5">
                            <div class="flex items-center gap-3">
                                <div class="w-11 h-11 rounded-xl flex items-center justify-center text-lg border border-slate-50 transition-all duration-300"
                                    :class="delivery.type === 'pickup' ? 'bg-blue-50 text-blue-500 group-hover:bg-blue-500 group-hover:text-white' : 'bg-purple-50 text-purple-500 group-hover:bg-purple-500 group-hover:text-white'">
                                    <i :class="delivery.type === 'pickup' ? 'fa-solid fa-truck-loading' : 'fa-solid fa-shipping-fast'"></i>
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 uppercase tracking-tight line-clamp-1 transition-colors">{{ delivery.name }}</h4>
                                    <p class="text-[9px] font-mono font-bold text-slate-400 mt-0.5">{{ delivery.invoice }}</p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-[8px] font-bold uppercase text-slate-400 tracking-widest mb-0.5">Jadwal</p>
                                <p class="text-[10px] font-bold text-slate-800">{{ delivery.time }}</p>
                            </div>
                        </div>

                        <div class="space-y-3 mb-6 flex-1">
                            <div class="flex items-start gap-3">
                                <i class="fa-solid fa-map-marker-alt text-slate-300 text-[10px] mt-1 shrink-0"></i>
                                <p class="text-xs font-medium text-slate-500 leading-relaxed line-clamp-2">{{ delivery.address }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="px-2.5 py-1 bg-slate-50 rounded-lg flex items-center gap-2 border border-slate-100 group-hover:bg-white group-hover:border-slate-200 transition-colors">
                                    <i class="fa-solid fa-tag text-[9px] text-slate-400"></i>
                                    <span class="text-[9px] font-bold uppercase text-slate-500">{{ delivery.service_name }}</span>
                                </div>
                            </div>
                        </div>

                        <button class="w-full py-2.5 bg-primary text-slate-50 text-[10px] font-bold uppercase tracking-widest rounded-xl text-center group-hover:bg-slate-900 group-hover:text-white transition-all border border-slate-100 group-hover:border-slate-900">
                            {{ delivery.status === 'selesai' ? 'Lihat Detail' : 'Lihat Rute' }}
                            <i class="fa-solid fa-arrow-right ml-2 text-[8px]"></i>
                        </button>
                    </div>
                </div>

                <!-- Pagination -->
                <div v-if="deliveries.links && deliveries.links.length > 3" class="flex justify-center gap-2 pt-6">
                    <button v-for="(link, k) in deliveries.links.filter(l => l.url)" :key="k"
                        @click="router.get(link.url, { tab: filters.tab, search: searchStr }, { preserveState: true, preserveScroll: true })"
                        class="w-10 h-10 rounded-xl flex items-center justify-center text-[10px] font-bold transition-all border"
                        :class="link.active ? 'bg-slate-900 border-slate-900 text-white shadow-sm' : 'bg-white border-slate-100 text-slate-400 hover:border-slate-200 hover:text-slate-900'"
                        v-html="link.label">
                    </button>
                </div>
            </div>
        </div>

        <div v-if="showCompleteModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showCompleteModal = false"></div>

            <div class="bg-surface border-2 border-text shadow-md w-full max-w-sm relative z-10 rounded-none overflow-hidden font-sans">
                <!-- Ticket Header -->
                <div class="p-4 border-b-2 border-text bg-container flex justify-between items-center">
                    <h3 class="font-bold text-text text-xs uppercase tracking-widest">Penyelesaian {{ selectedDeliveryForComplete?.type === 'pickup' ? 'Penjemputan' : 'Pengantaran' }}</h3>
                    <span class="text-[10px] font-mono text-muted">{{ selectedDeliveryForComplete?.invoice }}</span>
                </div>

                <form @submit.prevent="submitCompleteForm">
                    <div class="p-5 space-y-6 max-h-[75vh] overflow-y-auto hide-scrollbar">
                        <!-- Summary Card -->
                        <div class="border-2 border-dashed border-text p-3 bg-container/30 space-y-2 font-mono text-xs">
                            <div class="flex justify-between">
                                <span class="text-[10px] font-bold text-muted uppercase tracking-tight">Nama Pelanggan</span>
                                <span class="font-bold text-text truncate max-w-[150px] text-right">{{ selectedDeliveryForComplete?.name }}</span>
                            </div>
                            <div class="flex justify-between border-t border-dashed border-border pt-2">
                                <span class="text-[10px] font-bold text-muted uppercase tracking-tight">Layanan</span>
                                <span class="font-bold text-primary">{{ selectedDeliveryForComplete?.service_name }}</span>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <!-- Kondisi: Hanya tampil jika Penjemputan DAN layanan berbasis Kiloan (isKg) -->
                            <div v-if="selectedDeliveryForComplete?.type === 'pickup' && selectedDeliveryForComplete?.isKg">
                                <label class="block text-[10px] font-bold text-text uppercase tracking-widest mb-1.5 flex items-center gap-1">
                                    Berat Aktual (KG) <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <input type="number"
                                        v-model="completeForm.kg"
                                        step="0.1"
                                        placeholder="0.0"
                                        class="w-full bg-surface border-2 border-border rounded-none pl-3 pr-10 py-3 text-lg focus:border-text focus:ring-0 outline-none text-text font-mono font-bold placeholder:text-muted/40 uppercase" />
                                    <span class="absolute right-3 top-1/2 -translate-y-1/2 text-muted font-bold">KG</span>
                                </div>
                                <div v-if="completeForm.errors.kg" class="text-rose-500 text-[9px] font-bold mt-1 uppercase">{{ completeForm.errors.kg }}</div>
                                <p v-else class="text-[9px] text-muted font-mono mt-1 w-full text-right uppercase">Masukan Berat Pasti Pakaian</p>
                            </div>

                            <div>
                                <label class="block text-[10px] font-bold text-text uppercase tracking-widest mb-1.5">Upload Bukti <span class="lowercase text-muted font-normal">(opsional)</span></label>

                                <div v-if="imagePreviewUrl" class="mb-3 border-2 border-text p-1 relative group">
                                    <img :src="imagePreviewUrl" alt="Proof Preview" class="w-full h-32 object-cover object-center" />
                                    <div class="absolute inset-0 bg-black/60 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2 backdrop-blur-sm">
                                        <button type="button" @click="imagePreviewUrl = null; completeForm.proof_image = null" class="bg-rose-500 text-white text-[10px] uppercase font-bold px-3 py-1.5 border-2 border-transparent hover:border-white transition-all">Hapus Foto</button>
                                    </div>
                                </div>

                                <div v-if="!imagePreviewUrl" class="border-2 border-dashed border-border p-2 bg-container hover:border-text transition-colors">
                                    <input
                                        type="file"
                                        accept="image/*"
                                        @change="handleProofImageChange"
                                        class="w-full text-[10px] text-muted font-mono file:mr-3 file:py-1.5 file:px-3 file:rounded-none file:border-2 file:border-text file:text-[9px] file:font-bold file:uppercase file:bg-text file:text-surface hover:file:bg-muted transition-colors cursor-pointer"
                                    />
                                </div>
                                <div v-if="completeForm.errors.proof_image" class="text-rose-500 text-[9px] font-bold mt-1 uppercase">{{ completeForm.errors.proof_image }}</div>
                            </div>

                            <div>
                                <label class="block text-[10px] font-bold text-text uppercase tracking-widest mb-1.5">Catatan Tambahan <span class="lowercase text-muted font-normal">(opsional)</span></label>
                                <textarea
                                    v-model="completeForm.notes"
                                    rows="2"
                                    placeholder="TULIS CATATAN DISINI..."
                                    class="w-full bg-surface border-2 border-border rounded-none px-3 py-2 text-sm focus:border-text focus:ring-0 outline-none text-text font-mono transition-colors resize-none placeholder:text-muted/40"
                                ></textarea>
                                <div v-if="completeForm.errors.notes" class="text-rose-500 text-[9px] font-bold mt-1 uppercase">{{ completeForm.errors.notes }}</div>
                            </div>

                        </div>
                    </div>

                    <!-- Ticket Footer -->
                    <div class="p-4 flex gap-2 border-t-2 border-text bg-container">
                        <button
                            type="button"
                            @click="showCompleteModal = false"
                            class="flex-1 py-2 text-xs font-bold uppercase tracking-wider text-muted hover:text-text border-2 border-transparent transition-colors">
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="completeForm.processing"
                            class="flex-1 py-2 text-xs font-bold uppercase tracking-widest transition-all bg-emerald-600 hover:bg-emerald-700 text-surface border-2 border-emerald-600 disabled:opacity-50 shadow-md">
                            <i v-if="completeForm.processing" class="fas fa-spinner fa-spin mr-2"></i>
                            <span v-else>Selesaikan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </DashboardLayout>
</template>

<style scoped>
.hide-scrollbar::-webkit-scrollbar {
    display: none;
}
.hide-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
@keyframes dash {
    to {
        stroke-dashoffset: -12;
    }
}
</style>
