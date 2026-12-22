<template>
    <div class="mb-6 d-flex flex-column">
        <h1 class="text-h4 font-weight-bold mb-1">{{ title }}</h1>
        <p class="text-body-2 text-medium-emphasis">{{ description }}</p>
    </div>

    <BaseDataTable
        :title="title"
        :url="endpoint"
        :headers="headers"
        :query-params="extraParams"
        :show-export="monthlyProgress"
        :export-all-without-filters="false"
        export-file-name="dny-laporan-poin-bulanan.xlsx"
    >
        <template #header-actions>
            <div v-if="monthlyProgress" class="d-flex flex-wrap align-center ga-3">
                <v-select
                    v-model="selectedYear"
                    :items="years"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="bg-surface rounded-lg"
                    label="Tahun"
                    style="width: 108px"
                />
                <v-select
                    v-model="selectedMonth"
                    :items="months"
                    item-title="label"
                    item-value="value"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="bg-surface rounded-lg"
                    label="Bulan"
                    style="width: 152px"
                />
            </div>
            <div v-else class="d-flex flex-wrap align-center ga-3">
                <div
                    class="d-flex align-center ga-2 bg-surface pa-1 rounded-lg border"
                >
                    <span class="text-caption font-weight-medium px-2 pt-2"
                        >Dari:</span
                    >
                    <v-select
                        v-model="selectedMonthFrom"
                        aria-label="Bulan awal"
                        :items="months"
                        item-title="label"
                        item-value="value"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="mr-2"
                        style="width: 110px"
                    ></v-select>
                    <v-select
                        v-model="selectedYearFrom"
                        aria-label="Tahun awal"
                        :items="years"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="width: 80px"
                    ></v-select>
                </div>

                <div
                    class="d-flex align-center ga-2 bg-surface pa-1 rounded-lg border"
                >
                    <span class="text-caption font-weight-medium px-2 pt-2"
                        >Sampai:</span
                    >
                    <v-select
                        v-model="selectedMonthTo"
                        aria-label="Bulan akhir"
                        :items="months"
                        item-title="label"
                        item-value="value"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="mr-2"
                        style="width: 110px"
                    ></v-select>
                    <v-select
                        v-model="selectedYearTo"
                        aria-label="Tahun akhir"
                        :items="years"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="width: 80px"
                    ></v-select>
                </div>
            </div>
        </template>

        <template #item.period="{ item }">
            {{ formatPeriod(item.period) }}
        </template>

        <template #item.member.name="{ item }">
            <div class="d-flex flex-column py-2">
                <div class="font-weight-medium text-body-2">
                    {{ item.member?.name || "-" }}
                </div>
                <div class="text-caption text-medium-emphasis">
                    {{ item.member?.code || "-" }}
                </div>
            </div>
        </template>

        <template #item.member.level.name="{ item }">
            <div class="d-flex flex-column py-2">
                <BaseBadge
                    type="level"
                    :value="item.member?.level?.name"
                    class="mt-1"
                    size="x-small"
                    inline
                />
            </div>
        </template>

        <template #item.points="{ item }">
            <span class="font-weight-bold text-primary">{{
                formatPrice(item.points)
            }}</span>
        </template>

        <template #item.customer_count="{ item }">
            {{ formatPrice(item.customer_count) }}
        </template>

        <template #item.total_spending="{ item }">
            <span class="font-weight-medium">{{
                formatPrice(item.total_spending)
            }}</span>
        </template>

        <template #item.created_at="{ item }">
            {{ formatDateTime(item.created_at) }}
        </template>

        <template v-if="monthlyProgress" #item.actions="{ item }">
            <div class="d-flex justify-center">
                <v-btn
                    v-tooltip:top="'Detail Poin Bulanan'"
                    icon="mdi-eye-outline"
                    aria-label="Detail Poin Bulanan"
                    variant="outlined"
                    size="small"
                    class="rounded flex-shrink-0"
                    color="primary"
                    :width="36"
                    :height="36"
                    @click="openDetail(item)"
                />
            </div>
        </template>
    </BaseDataTable>

    <v-dialog v-if="monthlyProgress" v-model="detailOpen" max-width="768" scrollable>
        <v-card class="rounded-xl">
            <v-card-title class="d-flex align-center justify-space-between ga-3">
                <span>Log Poin Bulanan</span>
                <v-btn icon="mdi-close" variant="text" size="small" aria-label="Tutup" @click="detailOpen = false" />
            </v-card-title>
            <v-card-text v-if="detailOpen && detail">
                <p class="font-weight-medium">{{ detail.member.name }} ({{ detail.member.code }})</p>
                <p class="text-body-2 text-medium-emphasis mb-4">{{ formatPeriod(detail.period) }}</p>
                <BaseDataTable
                    :key="detailKey"
                    url="/admin/rewards/monthly-point-achievements/logs"
                    :query-params="detailParams"
                    :headers="logHeaders"
                    :show-search="false"
                    :show-view-columns="false"
                    table-height="min(340px, 45vh)"
                >
                    <template #item.transaction_code="{ item }">{{ item.transaction_code || "-" }}</template>
                    <template #item.points="{ item }">{{ formatPrice(item.points) }}</template>
                    <template #item.approved_at="{ item }">{{ formatDateTime(item.approved_at) }}</template>
                </BaseDataTable>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useFormatter } from "@/shared/composables/useFormatter";
import BaseDataTable from "@/shared/components/BaseDataTable.vue";
import BaseBadge from "@/shared/components/BaseBadge.vue";
import { PROJECT_START_YEAR, useDateFilter } from "@/shared/composables/useDateFilter";

const props = defineProps<{ monthlyProgress?: boolean }>();
const { formatPrice, formatDateTime } = useFormatter();
const title = computed(() => props.monthlyProgress ? "Laporan Poin Bulanan" : "Laporan Pencapaian Poin");
const description = computed(() => props.monthlyProgress
    ? "Lihat total belanja dan perolehan poin mitra per bulan."
    : "Halaman untuk melihat rekapitulasi pencapaian poin mitra per periode.");

const jakartaPeriod = new Intl.DateTimeFormat("en-CA", {
    timeZone: "Asia/Jakarta",
    year: "numeric",
    month: "2-digit",
}).formatToParts();
const jakartaYear = Number(jakartaPeriod.find((part) => part.type === "year")?.value);
const jakartaMonth = Number(jakartaPeriod.find((part) => part.type === "month")?.value);

const {
    selectedYear,
    selectedMonth,
    selectedYearFrom,
    selectedMonthFrom,
    selectedYearTo,
    selectedMonthTo,
    years: reportYears,
    months,
    getMonthName,
} = useDateFilter(props.monthlyProgress ? {
    initialYear: Math.max(jakartaYear, PROJECT_START_YEAR),
    initialMonth: jakartaMonth,
} : {});
const years = props.monthlyProgress
    ? Array.from({ length: Math.max(jakartaYear - PROJECT_START_YEAR + 1, 1) }, (_, index) => Math.max(jakartaYear, PROJECT_START_YEAR) - index)
    : reportYears;

const extraParams = computed(() => props.monthlyProgress
    ? { year_from: selectedYear.value, month_from: selectedMonth.value, year_to: selectedYear.value, month_to: selectedMonth.value }
    : { year_from: selectedYearFrom.value, month_from: selectedMonthFrom.value, year_to: selectedYearTo.value, month_to: selectedMonthTo.value });
const endpoint = computed(() => props.monthlyProgress
    ? "/admin/rewards/monthly-point-achievements"
    : "/admin/rewards/point-achievements");

type Period = { year: number; month: number };
type PointAchievement = {
    member: { id: number; name: string; code: string };
    period: Period;
};

const formatPeriod = (period: Period) => `${getMonthName(period.month)} ${period.year}`;
const detail = ref<PointAchievement | null>(null);
const detailOpen = ref(false);
const detailParams = computed(() => detail.value ? {
    member_id: detail.value.member.id,
    year: detail.value.period.year,
    month: detail.value.period.month,
} : {});
const detailKey = computed(() => detail.value
    ? `${detail.value.member.id}-${detail.value.period.year}-${detail.value.period.month}`
    : "");

function openDetail(item: PointAchievement) {
    detail.value = item;
    detailOpen.value = true;
}

const logHeaders = [
    { title: "Kode Transaksi", key: "transaction_code", sortable: false },
    { title: "Waktu Perolehan", key: "approved_at", sortable: false },
    { title: "Poin Bulanan", key: "points", align: "end", sortable: false },
];

const headers = [
    {
        title: "Periode",
        key: "period",
        align: "start",
        sortable: false,
        exportValue: (item: PointAchievement) => formatPeriod(item.period),
    },
    {
        title: "Mitra",
        key: "member.name",
        type: "text",
        align: "start",
        sortable: false,
        filter: true,
        filterLabel: "Nama Mitra",
        placeholder: "Masukkan Nama Mitra",
    },
    {
        title: "Kode Mitra",
        key: "member.code",
        type: "text",
        align: "start",
        visible: false,
        export: true,
        sortable: false,
        filter: true,
        placeholder: "Masukkan Kode Mitra",
    },
    {
        title: "Level",
        key: "member.level.name",
        type: "select",
        align: "center",
        sortable: false,
        filter: true,
        options: [
            { value: "Distributor", label: "Distributor" },
            { value: "Agen Utama", label: "Agen Utama" },
            { value: "Reseller", label: "Reseller" },
        ],
        placeholder: "Pilih Level",
    },
    {
        title: "Total Belanja (Rp)",
        key: "total_spending",
        align: "right",
        sortable: true,
    },
    ...(!props.monthlyProgress ? [{
        title: "Jumlah Pelanggan",
        key: "customer_count",
        align: "right",
        sortable: true,
    }] : []),
    {
        title: props.monthlyProgress ? "Poin Bulanan" : "Poin",
        key: "points",
        align: "right",
        sortable: true,
    },
    {
        title: props.monthlyProgress ? "Waktu Pencapaian Terakhir" : "Waktu Pencapaian",
        key: "created_at",
        type: "date",
        align: "start",
        sortable: true,
        filter: false,
        exportValue: (item: { created_at: string | null }) => formatDateTime(item.created_at),
    },
    ...(props.monthlyProgress ? [{
        title: "Detail",
        key: "actions",
        align: "center",
        minWidth: 72,
        sortable: false,
        export: false,
    }] : []),
];
</script>
