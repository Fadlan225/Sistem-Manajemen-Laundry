<script setup>
import { Head, router, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import DashboardLayout from '@/Layouts/dashboard.vue';

const props = defineProps({
    deliveries: Object,
    stats: Object,
    filters: Object,
});

const searchStr = ref(props.filters.search || '');
const dateFilter = ref(props.filters.date || '');

// Custom debounce function
const debounce = (cb, delay) => {
    let timeout;
    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => cb(...args), delay);
    };
};

watch(searchStr, debounce((value) => {
    router.get(route('kurir.riwayat'), {
        search: value,
        date: dateFilter.value
    }, { preserveState: true, preserveScroll: true, replace: true });
}, 300));

watch(dateFilter, (value) => {
    router.get(route('kurir.riwayat'), {
        search: searchStr.value,
        date: value
    }, { preserveState: true, preserveScroll: true, replace: true });
});

function highlight(text, query) {
    if (!query || !text) return text;
    const escaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const regex = new RegExp(`(${escaped})`, 'gi');
    return String(text).replace(regex, '<mark class="bg-yellow-200 text-yellow-900 rounded px-0.5">$1</mark>');
}
</script>

<template>
    <Head title="Riwayat Tugas - Kurir" />
    <DashboardLayout title="Riwayat Tugas">
        <div class="space-y-6 pb-20 animate-in">
            <!-- Header Section with Stats -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 xl:gap-6">
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex items-center gap-5">
                    <div class="w-14 h-14 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl shadow-inner">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </div>
                    <div>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Total Selesai</p>
                        <p class="text-3xl font-black text-slate-800 leading-none">{{ stats.total }}</p>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex items-center gap-5">
                    <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center text-2xl shadow-inner">
                        <i class="fa-solid fa-box-open"></i>
                    </div>
                    <div>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Total Pickup</p>
                        <p class="text-3xl font-black text-slate-800 leading-none">{{ stats.pickup }}</p>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex items-center gap-5">
                    <div class="w-14 h-14 rounded-2xl bg-purple-50 text-purple-600 flex items-center justify-center text-2xl shadow-inner">
                        <i class="fa-solid fa-motorcycle"></i>
                    </div>
                    <div>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Total Antar</p>
                        <p class="text-3xl font-black text-slate-800 leading-none">{{ stats.delivery }}</p>
                    </div>
                </div>
            </div>

            <!-- Filter Section -->
            <div class="bg-white border border-slate-100 rounded-3xl p-4 shadow-sm flex flex-col lg:flex-row justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400">
                        <i class="fa-solid fa-filter"></i>
                    </div>
                    <div>
                        <h3 class="text-xs font-black text-slate-800 uppercase tracking-wider">Filter Riwayat</h3>
                        <p class="text-[10px] text-slate-400 uppercase tracking-tight font-bold">Cari data tugas lama</p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-3">
                    <div class="relative w-full sm:w-auto">
                        <input type="date" v-model="dateFilter"
                            class="w-full sm:w-[180px] bg-slate-50 border-none rounded-2xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary/20 outline-none transition-all font-bold text-slate-700" />
                        <button v-if="dateFilter" @click="dateFilter = ''" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-300 hover:text-rose-500 transition-colors">
                            <i class="fa-solid fa-circle-xmark"></i>
                        </button>
                    </div>

                    <div class="relative w-full sm:w-[300px]">
                        <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-300"></i>
                        <input type="text" v-model="searchStr" placeholder="Cari invoice atau nama..."
                            class="w-full bg-slate-50 border-none rounded-2xl pl-11 pr-4 py-3 text-sm focus:ring-2 focus:ring-primary/20 outline-none transition-all font-bold text-slate-700 placeholder:text-slate-300 placeholder:font-medium" />
                    </div>
                </div>
            </div>

            <!-- Content Area -->
            <div class="space-y-4">
                <div v-if="deliveries.data.length === 0" class="bg-white border border-dashed border-slate-200 rounded-[2.5rem] py-20 text-center">
                    <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-200">
                        <i class="fa-solid fa-folder-open text-4xl"></i>
                    </div>
                    <p class="text-slate-400 text-sm font-bold uppercase tracking-widest">Tidak ada riwayat ditemukan</p>
                </div>

                <div v-for="delivery in deliveries.data" :key="delivery.id" 
                    class="bg-white p-6 rounded-[2.5rem] shadow-sm border border-slate-50 flex flex-col md:flex-row md:items-center justify-between group hover:shadow-md transition-all gap-6">
                    
                    <div class="flex items-center gap-6 min-w-0">
                        <!-- Icon Circle -->
                        <div class="w-20 h-20 rounded-[2.2rem] flex items-center justify-center flex-shrink-0 shadow-inner relative"
                            :class="delivery.type === 'pickup' ? 'bg-blue-50 text-blue-500' : 'bg-purple-50 text-purple-500'">
                            <i class="text-3xl" :class="delivery.type === 'pickup' ? 'fa-solid fa-box-open' : 'fa-solid fa-motorcycle'"></i>
                            <!-- Status Badge Overlapping -->
                            <div class="absolute -top-1 -right-1 w-6 h-6 bg-emerald-500 text-white rounded-full flex items-center justify-center text-[10px] border-4 border-white">
                                <i class="fa-solid fa-check"></i>
                            </div>
                        </div>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                <p class="text-[10px] font-mono font-black text-primary leading-none uppercase tracking-tighter" v-html="highlight(delivery.invoice, searchStr)"></p>
                                <span class="bg-slate-100 text-slate-500 text-[8px] font-black px-2 py-0.5 rounded-full uppercase">{{ delivery.completed_at }}</span>
                            </div>
                            <h4 class="text-xl font-bold text-slate-800 truncate uppercase tracking-tight" v-html="highlight(delivery.name, searchStr)"></h4>
                            <div class="flex items-center text-slate-400 text-xs mt-1 italic">
                                <i class="fa-solid fa-location-dot mr-1.5 text-rose-500 flex-shrink-0"></i>
                                <span class="truncate">{{ delivery.address }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Details & Actions -->
                    <div class="flex flex-col sm:flex-row md:flex-col lg:flex-row items-center gap-3 sm:justify-end">
                        <div class="flex flex-col items-end mr-4 hidden lg:flex">
                            <span class="text-[9px] font-black text-slate-300 uppercase tracking-widest">Layanan</span>
                            <span class="text-xs font-bold text-slate-600 uppercase">{{ delivery.service_name }}</span>
                        </div>

                        <div class="flex items-center gap-2 w-full sm:w-auto">
                            <!-- View Image Proof if exists -->
                            <a v-if="delivery.proof_image" :href="delivery.proof_image" target="_blank"
                                class="w-12 h-12 flex items-center justify-center rounded-2xl bg-emerald-50 text-emerald-500 hover:bg-emerald-100 transition-all shadow-sm border border-emerald-100 group/img"
                                title="Lihat Bukti">
                                <i class="fa-solid fa-image text-lg group-hover/img:scale-110 transition-transform"></i>
                            </a>

                            <Link :href="route('kurir.detail', delivery.order_db_id)" 
                                class="flex-1 sm:flex-none px-8 py-4 bg-slate-900 text-white font-black rounded-[1.5rem] text-sm shadow-xl shadow-slate-200 hover:scale-105 transition-all uppercase tracking-tighter flex items-center justify-center gap-2">
                                <i class="fa-solid fa-eye text-xs"></i> Detail
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pagination -->
            <div v-if="deliveries.links && deliveries.links.length > 3" class="mt-10 flex justify-center">
                <nav class="flex items-center gap-1">
                    <template v-for="(link, key) in deliveries.links" :key="key">
                        <button
                            @click="link.url && router.get(link.url, { search: searchStr, date: dateFilter }, { preserveState: true, preserveScroll: true })"
                            :disabled="!link.url"
                            v-html="link.label"
                            class="min-w-[40px] h-10 flex items-center justify-center rounded-xl text-sm font-bold transition-all"
                            :class="[
                                link.active ? 'bg-primary text-white shadow-lg shadow-primary/20' : 'bg-white border border-slate-100 text-slate-400 hover:bg-slate-50',
                                !link.url ? 'opacity-30 cursor-not-allowed' : 'cursor-pointer'
                            ]"
                        ></button>
                    </template>
                </nav>
            </div>
        </div>
    </DashboardLayout>
</template>

<style scoped>
.animate-in {
    animation: fadeIn 0.6s ease-out;
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(15px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Custom scrollbar for better aesthetics */
::-webkit-scrollbar {
    width: 6px;
}
::-webkit-scrollbar-track {
    background: transparent;
}
::-webkit-scrollbar-thumb {
    background: #e2e8f0;
    border-radius: 10px;
}
::-webkit-scrollbar-thumb:hover {
    background: #cbd5e1;
}
</style>