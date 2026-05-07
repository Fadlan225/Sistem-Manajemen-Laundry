<script setup>
/**
 * BranchSelector.vue
 *
 * Emits:
 *   @update:branch  – full branch object with distance_metres & ongkir
 *
 * Usage:
 *   <BranchSelector :user-lat="lat" :user-lng="lng"
 *                   @update:branch="onBranchSelected" />
 */
import { ref, onMounted, watch } from 'vue';

const props = defineProps({
    userLat:       { type: Number, default: null },
    userLng:       { type: Number, default: null },
    modelValue:    { type: Object, default: null },    // selected branch
});

const emit = defineEmits(['update:branch', 'update:modelValue']);

const branches     = ref([]);
const selected     = ref(null);
const loading      = ref(false);
const error        = ref('');
const open         = ref(false);

const formatRupiah = (val) => 'Rp' + new Intl.NumberFormat('id-ID').format(val ?? 0);

async function fetchNearest(lat, lng) {
    if (!lat || !lng) return;
    loading.value = true;
    error.value   = '';
    try {
        const res  = await fetch(`/branches/nearest?lat=${lat}&lng=${lng}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        branches.value = data.branches ?? [];
        const nearest  = data.nearest ?? branches.value[0] ?? null;
        if (nearest && !selected.value) {
            selectBranch(nearest);
        }
    } catch (e) {
        error.value = 'Gagal memuat data cabang.';
    } finally {
        loading.value = false;
    }
}

function selectBranch(branch) {
    selected.value = branch;
    open.value     = false;
    emit('update:branch', branch);
    emit('update:modelValue', branch);
}

// Re-fetch when user location changes
watch([() => props.userLat, () => props.userLng], ([lat, lng]) => {
    if (lat && lng) fetchNearest(lat, lng);
}, { immediate: false });

onMounted(() => {
    if (props.userLat && props.userLng) {
        fetchNearest(props.userLat, props.userLng);
    }
});
</script>

<template>
    <div class="relative">
        <!-- Trigger Button -->
        <button
            type="button"
            @click="open = !open"
            class="w-full flex items-center justify-between gap-3 px-4 py-3 bg-white border-2 rounded-xl text-left transition-all"
            :class="open ? 'border-[#E30613]' : 'border-gray-200 hover:border-gray-300'"
        >
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-red-50 flex items-center justify-center shrink-0">
                    <i class="fas fa-store text-[#E30613] text-sm"></i>
                </div>
                <div class="min-w-0" v-if="selected">
                    <p class="text-xs font-black text-gray-900 truncate">{{ selected.name }}</p>
                    <p class="text-[10px] text-gray-400 font-bold">
                        {{ selected.distance_label ?? '' }}
                        <span v-if="selected.ongkir" class="text-[#E30613] ml-1">· {{ formatRupiah(selected.ongkir) }}</span>
                    </p>
                </div>
                <div v-else-if="loading" class="text-[11px] text-gray-400 font-bold">
                    <i class="fas fa-spinner fa-spin mr-1"></i> Mencari cabang terdekat...
                </div>
                <div v-else class="text-[11px] text-gray-400 font-bold">Pilih Cabang</div>
            </div>
            <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform shrink-0"
               :class="open ? 'rotate-180' : ''"></i>
        </button>

        <!-- Dropdown -->
        <transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0 translate-y-1"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="open"
                class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-xl overflow-hidden"
            >
                <div v-if="loading" class="px-4 py-6 text-center text-[11px] text-gray-400">
                    <i class="fas fa-spinner fa-spin mr-2"></i> Memuat...
                </div>
                <div v-else-if="error" class="px-4 py-4 text-[11px] text-red-500 font-bold">
                    {{ error }}
                </div>
                <ul v-else class="divide-y divide-gray-50 max-h-72 overflow-y-auto">
                    <li v-for="branch in branches" :key="branch.id">
                        <button
                            type="button"
                            @click="selectBranch(branch)"
                            class="w-full px-4 py-3 flex items-start gap-3 text-left hover:bg-red-50/50 transition-colors"
                            :class="selected?.id === branch.id ? 'bg-red-50' : ''"
                        >
                            <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 mt-0.5"
                                 :class="selected?.id === branch.id ? 'bg-[#E30613] text-white' : 'bg-gray-100 text-gray-400'">
                                <i class="fas fa-store text-xs"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-[11px] font-black text-gray-900 leading-tight">{{ branch.name }}</p>
                                <p class="text-[10px] text-gray-400 mt-0.5 leading-tight truncate">{{ branch.address }}</p>
                                <div class="flex items-center gap-2 mt-1">
                                    <span v-if="branch.distance_label" class="text-[9px] font-black text-blue-500 bg-blue-50 px-1.5 py-0.5 rounded-full">
                                        <i class="fas fa-location-arrow mr-0.5"></i>{{ branch.distance_label }}
                                    </span>
                                    <span v-if="branch.ongkir" class="text-[9px] font-black text-[#E30613] bg-red-50 px-1.5 py-0.5 rounded-full">
                                        Ongkir {{ formatRupiah(branch.ongkir) }}
                                    </span>
                                </div>
                            </div>
                            <i v-if="selected?.id === branch.id" class="fas fa-check-circle text-[#E30613] text-sm shrink-0 mt-1"></i>
                        </button>
                    </li>
                    <li v-if="!branches.length" class="px-4 py-6 text-center text-[11px] text-gray-400">
                        Tidak ada cabang tersedia.
                    </li>
                </ul>
            </div>
        </transition>

        <!-- Click outside to close -->
        <div v-if="open" class="fixed inset-0 z-40" @click="open = false"></div>
    </div>
</template>
