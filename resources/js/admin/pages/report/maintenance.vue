<template>
    <div class="maintenance-page">
        <v-card variant="flat" class="border rounded-lg mb-5">
            <v-card-text class="d-flex justify-space-between align-center flex-wrap ga-5 pa-5">
                <div>
                    <h1 class="text-body-2 font-weight-medium text-primary mb-1">Laporan Maintenance</h1>
                    <div class="d-flex align-center ga-2">
                        <span class="text-body-2 text-medium-emphasis">Saldo:</span>
                        <strong class="text-h4 font-weight-bold tabular-numbers" :class="balance === null ? 'text-medium-emphasis' : balance < 0 ? 'text-error' : 'text-success'">
                            {{ loading ? '…' : balance === null ? '—' : `${balance < 0 ? '-' : ''}Rp${formatPrice(Math.abs(balance))}` }}
                        </strong>
                    </div>
                </div>
                <div class="d-flex align-center ga-3 maintenance-period">
                    <v-icon size="18" color="medium-emphasis">mdi-calendar-outline</v-icon>
                    <span class="text-body-2 text-no-wrap">Filter Periode:</span>
                    <v-select v-model="year" :items="years" aria-label="Tahun Maintenance" variant="outlined" density="compact" hide-details style="min-width: 110px" />
                </div>
            </v-card-text>
        </v-card>

        <v-alert v-if="error" type="error" variant="tonal" class="mb-4">
            {{ error }}
            <v-btn variant="text" size="small" @click="reload">Coba Lagi</v-btn>
        </v-alert>

        <BaseDataTable :headers="headers" :items="months" :loading="loading" :show-search="false" :show-refresh="false" :items-per-page="-1" table-height="calc(100vh - 300px)">
            <template #header-actions>
                <v-btn v-if="showTopUp" variant="outlined" prepend-icon="mdi-wallet-plus-outline" class="text-none" @click="openDeposit">Catat Deposit</v-btn>
                <v-btn icon="mdi-refresh" variant="text" aria-label="Muat ulang Maintenance" :loading="loading" @click="reload" />
            </template>
            <template #item.detail="{ item }">
                <div class="d-flex justify-center">
                    <v-btn icon="mdi-eye-outline" variant="outlined" size="small" color="primary" class="rounded flex-shrink-0" :width="36" :height="36" :aria-label="`Detail Maintenance ${item.month_formatted} ${year}`" @click="openHistory(item)" />
                </div>
            </template>
            <template v-for="column in moneyColumns" :key="column.key" #[`item.${column.key}`]="{ item }">
                <span class="tabular-numbers" :class="item[column.key] < 0 ? 'text-error' : ''">{{ formatPrice(item[column.key === 'royalty' ? 'bill' : column.key]) }}</span>
            </template>
            <template #item.status="{ item }">
                <v-chip :color="item.status === 'Lunas' ? 'success' : item.status === 'Belum Lunas' ? 'warning' : undefined" size="small" variant="tonal">{{ item.status }}</v-chip>
            </template>
            <template #bottom><span /></template>
        </BaseDataTable>

        <v-dialog v-if="showTopUp" v-model="depositOpen" max-width="500" :persistent="saving" scrollable>
            <v-card rounded="xl">
                <v-card-title class="maintenance-dialog-title d-flex align-center justify-space-between px-6 pt-5">
                    <span class="text-h6 text-wrap">Catat Deposit Maintenance</span>
                    <v-btn icon="mdi-close" variant="text" size="small" class="flex-shrink-0" aria-label="Tutup formulir deposit" :disabled="saving" @click="depositOpen = false" />
                </v-card-title>
                <v-form @submit.prevent="saveDeposit">
                    <v-card-text class="px-6">
                        <p class="text-body-2 text-medium-emphasis mb-5">Catat deposit yang sudah diterima. Pencatatan ini tidak melakukan transfer uang.</p>
                        <v-alert v-if="depositError" type="error" variant="tonal" class="mb-4">{{ depositError }}</v-alert>
                        <v-alert v-if="pendingDeposit" type="info" variant="tonal" class="mb-4">Deposit sebelumnya belum terkonfirmasi. Simpan kembali dengan data yang sama untuk memeriksa hasilnya tanpa mencatat dua kali.</v-alert>
                        <v-text-field v-model="formattedDeposit" label="Nominal Deposit (Rp)" type="text" inputmode="numeric" variant="outlined" density="comfortable" :disabled="saving || pendingDeposit" @input="syncDepositInput" />
                        <v-textarea v-model="note" label="Keterangan" variant="outlined" rows="3" counter="1000" maxlength="1000" :disabled="saving || pendingDeposit" />
                    </v-card-text>
                    <v-card-actions class="px-6 pb-5">
                        <v-spacer />
                        <v-btn variant="outlined" class="text-none" :disabled="saving" @click="depositOpen = false">Batal</v-btn>
                        <v-btn type="submit" color="primary" variant="flat" class="text-none" :loading="saving" :disabled="!validDeposit || saving">Simpan Deposit</v-btn>
                    </v-card-actions>
                </v-form>
            </v-card>
        </v-dialog>

        <v-dialog v-model="historyOpen" max-width="1100" scrollable>
            <v-card rounded="xl">
                <v-card-title class="maintenance-dialog-title d-flex align-center justify-space-between px-6 pt-5">
                    <span class="text-h6 text-wrap">Riwayat Maintenance — {{ historyTitle }}</span>
                    <v-btn icon="mdi-close" variant="text" size="small" class="flex-shrink-0" aria-label="Tutup riwayat Maintenance" @click="historyOpen = false" />
                </v-card-title>
                <v-card-text>
                    <BaseDataTable v-if="historyOpen" :key="`${historyParams.year}-${historyParams.month}`" url="/admin/maintenance/log" :query-params="historyParams" :headers="historyHeaders" table-height="min(50vh, 450px)">
                        <template #item.value="{ item }"><span class="tabular-numbers">{{ formatPrice(item.value) }}</span></template>
                        <template #item.type="{ item }"><v-chip size="small" variant="tonal" :color="item.type === 'in' ? 'success' : 'warning'">{{ item.type === 'in' ? 'Deposit' : 'Tagihan' }}</v-chip></template>
                    </BaseDataTable>
                </v-card-text>
                <v-card-actions class="px-6 pb-5"><v-spacer /><v-btn color="primary" variant="flat" class="text-none" @click="historyOpen = false">Tutup</v-btn></v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, watch } from "vue";
import { useRoute } from "vue-router";
import BaseDataTable from "@/shared/components/BaseDataTable.vue";
import { useMaintenance } from "@/admin/composables/useMaintenance";
import { useFormatter } from "@/shared/composables/useFormatter";
import { useSnackbarStore } from "@/shared/stores/snackbar";

const maintenance = useMaintenance();
const { year, years, balance, months, loading, error, reload, initialize, depositOpen, deposit, note, depositError, saving, pendingDeposit, validDeposit, openDeposit, submitDeposit, historyOpen, historyParams, historyTitle, openHistory } = maintenance;
const { formatPrice } = useFormatter();
const snackbar = useSnackbarStore();
const route = useRoute();
const showTopUp = computed(() => route.query.topup === "1");
const formattedDeposit = computed({
    get: () => deposit.value.replace(/\B(?=(\d{3})+(?!\d))/g, "."),
    set: (value: string | null) => {
        const digits = String(value ?? "").replace(/\./g, "");
        if (/^\d*$/.test(digits)) deposit.value = digits.replace(/^0+(?=\d)/, "");
    },
});
const syncDepositInput = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const digitsBeforeCursor = input.value.slice(0, input.selectionStart ?? input.value.length).replace(/\D/g, "").length;
    const formatted = formattedDeposit.value;
    if (input.value === formatted) return;
    let cursor = 0;
    let digits = 0;
    while (cursor < formatted.length && digits < digitsBeforeCursor) {
        if (/\d/.test(formatted[cursor])) digits++;
        cursor++;
    }
    input.value = formatted;
    input.setSelectionRange(cursor, cursor);
};
const moneyColumns = [
    { key: "top_up", title: "Top Up (Rp)" },
    { key: "royalty", title: "Maintenance (Rp)" },
    { key: "bill", title: "Tagihan (Rp)" },
    { key: "paid", title: "Terbayar (Rp)" },
    { key: "unpaid", title: "Belum Terbayar (Rp)" },
    { key: "saldo", title: "Saldo (Rp)" },
];
const headers = [
    { key: "detail", title: "Detail", sortable: false, align: "center", width: 70 },
    { key: "month_formatted", title: "Bulan", sortable: false },
    ...moneyColumns.map(column => ({ ...column, sortable: false, align: "end" })),
    { key: "status", title: "Status", sortable: false, align: "center" },
];
const historyHeaders = [
    { key: "input_at", title: "Tanggal", type: "text", sortable: true },
    { key: "type", title: "Jenis", sortable: false, align: "center" },
    { key: "value", title: "Nominal (Rp)", sortable: true, align: "end" },
    { key: "note", title: "Keterangan", type: "text", search: true, sortable: false },
    { key: "reference", title: "Referensi", sortable: false },
];
const saveDeposit = async () => {
    if (!showTopUp.value) return;
    if (await submitDeposit()) snackbar.showMessage("Deposit Maintenance berhasil dicatat.");
};
watch(showTopUp, visible => {
    if (!visible) depositOpen.value = false;
});
watch(year, reload);
onMounted(initialize);
</script>

<style scoped>
.maintenance-page { min-width: 0; }
.maintenance-dialog-title { gap: 12px; }
.maintenance-dialog-title > span { min-width: 0; }
.maintenance-period { padding: 8px 12px; border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); border-radius: 8px; }
.tabular-numbers { font-variant-numeric: tabular-nums; white-space: nowrap; }
</style>
