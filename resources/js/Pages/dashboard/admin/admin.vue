<script setup>
import { Head, usePage, router, useForm, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DashboardLayout from '@/Layouts/dashboard.vue';
import {
  Chart as ChartJS,
  Title,
  Tooltip,
  Legend,
  BarElement,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  ArcElement,
  Filler
} from 'chart.js';
import { Bar, Line, Pie } from 'vue-chartjs';

ChartJS.register(
  Title,
  Tooltip,
  Legend,
  BarElement,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  ArcElement,
  Filler
);

const user = computed(() => usePage().props.auth.user);

const props = defineProps({
    stats: Object,
    recentOrders: Array,
    charts: Object, // { orders, revenue, status, users }
    banners: { type: Array, default: () => [] },
});

// ── Helpers ──────────────────────────────────────────────────────────
function formatRupiah(val) {
    if (!val && val !== 0) return 'Rp 0';
    const num = parseFloat(val);
    if (num >= 1_000_000_000) return 'Rp ' + (num / 1_000_000_000).toFixed(1) + 'M';
    if (num >= 1_000_000)     return 'Rp ' + (num / 1_000_000).toFixed(1) + 'Jt';
    if (num >= 1_000)         return 'Rp ' + (num / 1_000).toFixed(0) + 'rb';
    return 'Rp ' + num.toLocaleString('id-ID');
}

function formatTrend(val) {
    if (val === null || val === undefined) return 'Bulan ini';
    return (val >= 0 ? '+' : '') + val + '%';
}

function trendColor(val) {
    if (val === null || val === undefined) return 'text-sky-600 bg-sky-50';
    return val >= 0 ? 'text-emerald-600 bg-emerald-50' : 'text-rose-600 bg-rose-50';
}

function statusLabel(status) {
    const map = {
        pending:  { label: 'PENDING',       cls: 'text-amber-600 bg-amber-50' },
        diproses: { label: 'DIPROSES',      cls: 'text-blue-600 bg-blue-50' },
        selesai:  { label: 'SELESAI',       cls: 'text-emerald-600 bg-emerald-50' },
        diantar:  { label: 'SEDANG DIANTAR', cls: 'text-violet-600 bg-violet-50' },
        diterima: { label: 'DITERIMA',      cls: 'text-emerald-600 bg-emerald-50' },
    };
    return map[status] ?? { label: status?.toUpperCase() ?? '-', cls: 'text-muted bg-container' };
}

// ── Stat cards config ─────────────────────────────────────────────────
const statCards = computed(() => [
    {
        label: 'Total Pesanan',
        value: (props.stats?.totalOrders ?? 0).toLocaleString('id-ID'),
        trend: formatTrend(props.stats?.orderTrend),
        trendCls: trendColor(props.stats?.orderTrend),
        icon: 'fa-box-archive',
        color: 'text-blue-600',
        bg: 'bg-blue-500/10',
    },
    {
        label: 'Total Pengguna',
        value: (props.stats?.totalUsers ?? 0).toLocaleString('id-ID'),
        trend: formatTrend(props.stats?.userTrend),
        trendCls: trendColor(props.stats?.userTrend),
        icon: 'fa-users',
        color: 'text-emerald-600',
        bg: 'bg-emerald-500/10',
    },
    {
        label: 'Pesanan Hari Ini',
        value: (props.stats?.todayOrders ?? 0).toLocaleString('id-ID'),
        trend: 'Hari Ini',
        trendCls: 'text-sky-600 bg-sky-50',
        icon: 'fa-clock',
        color: 'text-amber-600',
        bg: 'bg-amber-500/10',
    },
    {
        label: 'Pendapatan',
        value: formatRupiah(props.stats?.revenue),
        trend: formatTrend(props.stats?.revenueTrend),
        trendCls: trendColor(props.stats?.revenueTrend),
        icon: 'fa-wallet',
        color: 'text-rose-600',
        bg: 'bg-rose-500/10',
    },
]);

// ── Chart Configurations ──────────────────────────────────────────────
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#1e293b',
            titleFont: { size: 10, weight: 'bold' },
            bodyFont: { size: 10 },
            padding: 10,
            cornerRadius: 4,
            displayColors: false
        }
    },
    scales: {
        x: { grid: { display: false }, ticks: { font: { size: 9, weight: 'bold' }, color: '#94a3b8' } },
        y: { grid: { color: '#f1f5f9', drawBorder: false }, ticks: { font: { size: 9 }, color: '#94a3b8', maxTicksLimit: 5 } }
    }
};

const barChartData = computed(() => ({
    labels: props.charts.orders.map(d => d.label),
    datasets: [{
        label: 'Pesanan',
        data: props.charts.orders.map(d => d.value),
        backgroundColor: '#3b82f6',
        borderRadius: 4,
    }]
}));

const revenueChartData = computed(() => ({
    labels: props.charts.revenue.map(d => d.label),
    datasets: [{
        label: 'Pendapatan',
        data: props.charts.revenue.map(d => d.value),
        borderColor: '#f43f5e',
        backgroundColor: 'rgba(244, 63, 94, 0.1)',
        fill: true,
        tension: 0.4,
        pointRadius: 4,
        pointBackgroundColor: '#f43f5e',
    }]
}));

const userGrowthData = computed(() => ({
    labels: props.charts.users.map(d => d.label),
    datasets: [{
        label: 'Pengguna Baru',
        data: props.charts.users.map(d => d.value),
        borderColor: '#10b981',
        backgroundColor: 'rgba(16, 185, 129, 0.1)',
        fill: true,
        tension: 0.4,
    }]
}));

const statusChartData = computed(() => ({
    labels: props.charts.status.map(d => d.label),
    datasets: [{
        data: props.charts.status.map(d => d.value),
        backgroundColor: props.charts.status.map(d => d.color),
        borderWidth: 0,
    }]
}));

const pieOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            position: 'right',
            labels: { boxWidth: 8, font: { size: 9, weight: 'bold' }, color: '#64748b' }
        }
    }
};

// ═══════════════════════════════════════════════════════════════════════
//  BANNER CRUD
// ═══════════════════════════════════════════════════════════════════════

const bannerForm = useForm({
    image: null,
    is_active: true,
});

const previewUrl = ref(null);
const fileInput  = ref(null);

function onFileChange(e) {
    const file = e.target.files[0];
    if (!file) return;
    bannerForm.image = file;
    previewUrl.value = URL.createObjectURL(file);
}

function clearFile() {
    bannerForm.image = null;
    previewUrl.value = null;
    if (fileInput.value) fileInput.value.value = '';
}

function submitBanner() {
    bannerForm.post(route('admin.banners.store'), {
        forceFormData: true,
        onSuccess: () => {
            clearFile();
        },
    });
}

function toggleBanner(banner) {
    router.put(
        route('admin.banners.update', banner.id),
        { is_active: !banner.is_active },
        { preserveScroll: true }
    );
}

const deletingId = ref(null);

function deleteBanner(banner) {
    if (!confirm(`Hapus banner ini? Tindakan tidak dapat dibatalkan.`)) return;
    deletingId.value = banner.id;
    router.delete(route('admin.banners.destroy', banner.id), {
        preserveScroll: true,
        onFinish: () => { deletingId.value = null; },
    });
}

const flash = computed(() => usePage().props.flash ?? {});
</script>

<template>
    <Head title="Admin Console - HiWash" />

    <DashboardLayout title="Performance Dashboard">
        <div class="space-y-10 pb-20">

            <!-- Flash messages -->
            <transition name="toast">
                <div v-if="flash.success" class="fixed top-5 right-5 z-[100] bg-slate-900 text-white p-4 rounded-2xl shadow-2xl flex items-center gap-3 border border-white/10 backdrop-blur-md">
                    <div class="w-8 h-8 bg-emerald-500 rounded-full flex items-center justify-center">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <p class="text-xs font-bold uppercase tracking-wider">{{ flash.success }}</p>
                </div>
            </transition>

            <!-- Stat Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <div v-for="(item, index) in statCards" :key="index"
                    class="bg-white border border-slate-100 p-6 rounded-3xl shadow-sm hover:shadow-md transition-all group relative overflow-hidden">
                    <div class="absolute -right-4 -bottom-4 opacity-[0.03] group-hover:opacity-[0.08] transition-opacity">
                        <i :class="['fa-solid', item.icon]" class="text-8xl"></i>
                    </div>
                    <div class="flex items-center gap-4 mb-4">
                        <div :class="[item.bg, item.color]" class="w-12 h-12 rounded-2xl flex items-center justify-center text-xl shadow-inner">
                            <i :class="['fa-solid', item.icon]"></i>
                        </div>
                        <span class="text-[10px] font-black uppercase tracking-widest text-slate-400">{{ item.label }}</span>
                    </div>
                    <div class="flex items-baseline gap-2">
                        <h3 class="text-3xl font-black text-slate-800 tracking-tighter">{{ item.value }}</h3>
                        <span :class="['text-[10px] font-black px-2 py-0.5 rounded-full', item.trendCls]">{{ item.trend }}</span>
                    </div>
                </div>
            </div>

            <!-- Analytics Grid (4 Charts) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-4 gap-6">
                <!-- Order Trend -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Tren Pesanan</h4>
                        <i class="fa-solid fa-chart-simple text-blue-500"></i>
                    </div>
                    <div class="h-48">
                        <Bar :data="barChartData" :options="chartOptions" />
                    </div>
                </div>

                <!-- Revenue Trend -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Arus Pendapatan</h4>
                        <i class="fa-solid fa-wave-square text-rose-500"></i>
                    </div>
                    <div class="h-48">
                        <Line :data="revenueChartData" :options="chartOptions" />
                    </div>
                </div>

                <!-- User Growth -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Pertumbuhan User</h4>
                        <i class="fa-solid fa-user-plus text-emerald-500"></i>
                    </div>
                    <div class="h-48">
                        <Line :data="userGrowthData" :options="chartOptions" />
                    </div>
                </div>

                <!-- Status Distribution -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Status Pesanan</h4>
                        <i class="fa-solid fa-pie-chart text-purple-500"></i>
                    </div>
                    <div class="h-48">
                        <Pie :data="statusChartData" :options="pieOptions" />
                    </div>
                </div>
            </div>

            <!-- Recent Orders & Banners Section -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
                <!-- Recent Orders (2/3) -->
                <div class="xl:col-span-2 space-y-6">
                    <div class="flex items-center justify-between px-2">
                        <h3 class="text-xl font-black text-slate-800 uppercase tracking-tighter">Pesanan Terbaru</h3>
                        <Link :href="route('admin.orders')" class="text-[10px] font-black text-primary uppercase tracking-widest hover:underline">
                            Lihat Semua <i class="fa-solid fa-chevron-right ml-1"></i>
                        </Link>
                    </div>
                    <div class="bg-white border border-slate-100 rounded-[2.5rem] overflow-hidden shadow-sm">
                        <div v-if="!recentOrders?.length" class="p-20 text-center text-slate-300">
                            <i class="fa-solid fa-inbox text-4xl mb-4"></i>
                            <p class="text-xs font-bold uppercase">Belum ada pesanan</p>
                        </div>
                        <div v-else class="divide-y divide-slate-50">
                            <div v-for="order in recentOrders" :key="order.id" class="p-6 flex items-center justify-between group hover:bg-slate-50/50 transition-colors">
                                <div class="flex items-center gap-5">
                                    <div class="w-14 h-14 bg-slate-50 rounded-2xl flex flex-col items-center justify-center font-mono text-[9px] font-black uppercase text-slate-400 group-hover:bg-white group-hover:shadow-md transition-all">
                                        <span class="text-primary">INV</span>
                                        <span class="text-slate-800">#{{ String(order.id).padStart(3, '0') }}</span>
                                    </div>
                                    <div>
                                        <h4 class="font-black text-slate-800 group-hover:text-primary transition-colors text-sm uppercase tracking-tight">{{ order.customer }}</h4>
                                        <p class="text-[10px] text-slate-400 font-bold uppercase tracking-tighter mt-0.5">{{ order.service }} — {{ order.created_at }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-6">
                                    <div class="text-right hidden sm:block">
                                        <p class="text-[9px] font-black text-slate-300 uppercase tracking-widest">Nominal</p>
                                        <p class="text-sm font-black text-slate-800">{{ formatRupiah(order.total_price) }}</p>
                                    </div>
                                    <span :class="['text-[10px] font-black px-3 py-1 rounded-full', statusLabel(order.status).cls]">
                                        {{ statusLabel(order.status).label }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Banner Management (1/3) -->
                <div class="space-y-6">
                    <div class="flex items-center justify-between px-2">
                        <h3 class="text-xl font-black text-slate-800 uppercase tracking-tighter">Hero Banners</h3>
                        <span class="text-[10px] font-black text-slate-400 bg-slate-50 px-3 py-1 rounded-full uppercase">{{ banners.length }} Total</span>
                    </div>

                    <!-- Upload Form -->
                    <div class="bg-slate-900 text-white rounded-[2.5rem] p-6 shadow-xl shadow-slate-200">
                        <div class="flex items-center gap-3 mb-6">
                            <div class="w-10 h-10 rounded-2xl bg-white/10 flex items-center justify-center text-primary">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                            </div>
                            <p class="text-[10px] font-black uppercase tracking-widest">Tambah Banner Baru</p>
                        </div>

                        <form @submit.prevent="submitBanner" class="space-y-4">
                            <label class="block group cursor-pointer">
                                <div class="relative h-40 rounded-[2rem] border-2 border-dashed border-white/20 group-hover:border-primary/50 transition-all overflow-hidden flex flex-col items-center justify-center gap-3 bg-white/5">
                                    <img v-if="previewUrl" :src="previewUrl" class="absolute inset-0 w-full h-full object-cover opacity-60" />
                                    <div class="relative z-10 text-center">
                                        <i class="fa-solid fa-image text-3xl mb-2" :class="previewUrl ? 'text-white' : 'text-white/20'"></i>
                                        <p class="text-[10px] font-black uppercase tracking-widest text-white/40 group-hover:text-white transition-colors">
                                            {{ previewUrl ? 'Ganti Gambar' : 'Pilih File Banner' }}
                                        </p>
                                    </div>
                                    <input type="file" ref="fileInput" class="hidden" @change="onFileChange" accept="image/*" />
                                </div>
                            </label>

                            <div class="flex items-center justify-between bg-white/5 p-3 rounded-2xl">
                                <span class="text-[10px] font-black text-white/40 uppercase tracking-widest">Langsung Aktifkan</span>
                                <button type="button" @click="bannerForm.is_active = !bannerForm.is_active" 
                                    class="w-10 h-6 rounded-full transition-all relative p-1"
                                    :class="bannerForm.is_active ? 'bg-emerald-500' : 'bg-white/10'">
                                    <div class="w-4 h-4 bg-white rounded-full transition-transform" :class="bannerForm.is_active ? 'translate-x-4' : 'translate-x-0'"></div>
                                </button>
                            </div>

                            <div class="flex gap-2">
                                <button type="submit" :disabled="!bannerForm.image || bannerForm.processing"
                                    class="flex-1 py-4 bg-primary text-white text-[10px] font-black uppercase tracking-widest rounded-2xl hover:scale-[1.02] active:scale-[0.98] transition-all disabled:opacity-30 disabled:hover:scale-100 shadow-lg shadow-primary/20">
                                    <i v-if="bannerForm.processing" class="fa-solid fa-spinner animate-spin mr-2"></i>
                                    {{ bannerForm.processing ? 'Sedang Proses...' : 'Upload & Publish' }}
                                </button>
                                <button v-if="previewUrl" type="button" @click="clearFile" class="w-12 h-14 flex items-center justify-center rounded-2xl bg-white/5 hover:bg-rose-500/20 text-white/40 hover:text-rose-500 transition-all">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Banner List -->
                    <div class="space-y-3 max-h-[500px] overflow-y-auto pr-2 custom-scrollbar">
                        <div v-for="banner in banners" :key="banner.id" 
                            class="bg-white border border-slate-100 rounded-3xl p-3 shadow-sm hover:shadow-md transition-all flex items-center gap-4 group">
                            <div class="w-24 h-24 rounded-2xl overflow-hidden bg-slate-50 relative shrink-0 shadow-inner">
                                <img :src="banner.image_url" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" />
                                <div class="absolute top-1 left-1">
                                    <div :class="banner.is_active ? 'bg-emerald-500' : 'bg-slate-300'" class="w-2.5 h-2.5 rounded-full border-2 border-white"></div>
                                </div>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-[9px] font-black text-slate-300 uppercase tracking-tighter mb-1">Upload on {{ banner.created_at }}</p>
                                <h5 class="text-[10px] font-black text-slate-800 uppercase truncate">Banner #{{ String(banner.id).padStart(3, '0') }}</h5>
                                <div class="flex items-center gap-2 mt-2">
                                    <button @click="toggleBanner(banner)" 
                                        :class="banner.is_active ? 'text-emerald-500 bg-emerald-50 hover:bg-emerald-100' : 'text-slate-400 bg-slate-50 hover:bg-slate-100'"
                                        class="px-3 py-1.5 rounded-xl text-[9px] font-black uppercase tracking-widest transition-all">
                                        {{ banner.is_active ? 'Active' : 'Draft' }}
                                    </button>
                                    <button @click="deleteBanner(banner)" :disabled="deletingId === banner.id"
                                        class="w-8 h-8 flex items-center justify-center rounded-xl bg-rose-50 text-rose-500 hover:bg-rose-500 hover:text-white transition-all shadow-sm">
                                        <i v-if="deletingId !== banner.id" class="fa-solid fa-trash-can text-[10px]"></i>
                                        <i v-else class="fa-solid fa-spinner animate-spin text-[10px]"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </DashboardLayout>
</template>

<style scoped>
.animate-in {
    animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.custom-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: #e2e8f0;
    border-radius: 10px;
}

/* Toast animation */
.toast-enter-active { transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); }
.toast-leave-active  { transition: all 0.3s ease; }
.toast-enter-from    { opacity: 0; transform: scale(0.9) translateY(20px); }
.toast-leave-to      { opacity: 0; transform: scale(0.9) translateX(20px); }

.font-serif {
    font-family: 'DM Serif Display', serif;
}
.font-mono {
    font-family: 'Space Mono', monospace;
}
</style>