import { computed, ref } from "vue";
import api from "@/shared/services/api";
import { useAuthStore } from "@/shared/stores/auth";

export interface MaintenanceMonth {
    period: string;
    month_formatted: string;
    top_up: number;
    royalty: number;
    min_royalty: number;
    insufficient: number;
    bill: number;
    paid: number;
    unpaid: number;
    saldo: number;
    status: string;
}

export function useMaintenance() {
    const administratorId = useAuthStore().user?.id;
    const pendingKey = `dny:maintenance:pending-deposit:${administratorId}`;
    const currentYear = Number(new Intl.DateTimeFormat("en", { timeZone: "Asia/Jakarta", year: "numeric" }).format(new Date()));
    const year = ref(currentYear);
    const years = ref(Array.from({ length: Math.max(1, currentYear - 2026 + 1) }, (_, index) => currentYear - index));
    const balance = ref<number | null>(null);
    const months = ref<MaintenanceMonth[]>([]);
    const loading = ref(false);
    const error = ref("");
    const depositOpen = ref(false);
    const deposit = ref("");
    const note = ref("");
    const depositError = ref("");
    const saving = ref(false);
    const reference = ref("");
    const pendingDeposit = ref(false);
    const historyOpen = ref(false);
    const historyParams = ref({ year: currentYear, month: 1 });
    const historyTitle = ref("");
    let request = 0;

    const validDeposit = computed(() => Number.isSafeInteger(Number(deposit.value))
        && Number(deposit.value) > 0 && Number(deposit.value) <= 4294967295
        && note.value.trim().length > 0 && note.value.trim().length <= 1000);

    const reload = async () => {
        const current = ++request;
        loading.value = true;
        error.value = "";
        months.value = [];
        balance.value = null;
        try {
            const [summary, monthly] = await Promise.all([
                api.get("/admin/maintenance/summary"),
                api.get("/admin/maintenance/monthly", { params: { year: year.value } }),
            ]);
            if (current !== request) return;
            const nextBalance = summary.data?.data?.results?.balance;
            const nextMonths = monthly.data?.data?.results;
            if (typeof nextBalance !== "number" || !Array.isArray(nextMonths)) throw new Error("Invalid maintenance response");
            balance.value = nextBalance;
            months.value = nextMonths;
        } catch (failure: any) {
            if (current === request) error.value = failure?.response?.data?.message || "Gagal memuat Maintenance. Silakan coba lagi.";
        } finally {
            if (current === request) loading.value = false;
        }
    };

    const initialize = async () => {
        try {
            const response = await api.get("/admin/maintenance/years");
            if (Array.isArray(response.data?.data?.results) && response.data.data.results.length) years.value = response.data.data.results;
        } catch {
            // Pilihan tahun lokal tetap tersedia bila endpoint pilihan gagal.
        }
        await reload();
    };

    const readPending = (): { value: number; note: string; reference: string } | null => {
        const saved = JSON.parse(localStorage.getItem(pendingKey) || "null");
        if (saved === null) return null;
        if (!Number.isSafeInteger(saved.value) || saved.value <= 0 || saved.value > 4294967295
            || typeof saved.note !== "string" || !saved.note.trim() || saved.note.length > 1000
            || typeof saved.reference !== "string" || !/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/.test(saved.reference)) {
            throw new Error("Referensi deposit tersimpan tidak dapat dibaca. Hubungi administrator untuk rekonsiliasi sebelum mencatat ulang.");
        }
        return saved;
    };

    const openDeposit = () => {
        if (saving.value) return;
        deposit.value = "";
        note.value = "";
        depositError.value = "";
        reference.value = crypto.randomUUID();
        pendingDeposit.value = false;
        try {
            const pending = readPending();
            if (pending) {
                deposit.value = String(pending.value);
                note.value = pending.note;
                reference.value = pending.reference;
                pendingDeposit.value = true;
            }
        } catch (failure: any) {
            depositError.value = failure.message || "Penyimpanan referensi deposit tidak tersedia.";
        }
        depositOpen.value = true;
    };

    const clearPending = (confirmedReference: string) => {
        try {
            if (readPending()?.reference === confirmedReference) localStorage.removeItem(pendingKey);
            pendingDeposit.value = false;
        } catch {
            // Jangan menghapus referensi yang tidak dapat diverifikasi atau milik percobaan lain.
        }
    };

    const submitDeposit = async (): Promise<boolean> => {
        if (saving.value) return false;
        if (!validDeposit.value) {
            depositError.value = "Isi nominal rupiah bulat lebih dari nol dan keterangan deposit.";
            return false;
        }
        saving.value = true;
        depositError.value = "";
        const submittedReference = reference.value;
        let requestSent = false;
        try {
            if (!administratorId) throw new Error("Sesi administrator tidak tersedia. Silakan masuk ulang.");
            const payload = {
                value: Number(deposit.value), note: note.value.trim(), reference: submittedReference,
            };
            const pending = readPending();
            if (pending && (pending.value !== payload.value || pending.note !== payload.note || pending.reference !== payload.reference)) {
                throw new Error("Masih ada deposit yang belum terkonfirmasi. Buka ulang formulir untuk mencoba kembali dengan data yang sama.");
            }
            localStorage.setItem(pendingKey, JSON.stringify(payload));
            pendingDeposit.value = true;
            requestSent = true;
            const response = await api.post("/admin/maintenance/topup", payload);
            if (!response.data?.success) throw new Error("Deposit belum terkonfirmasi.");
        } catch (failure: any) {
            if (requestSent && failure?.response?.status === 422) clearPending(submittedReference);
            depositError.value = failure?.response?.data?.message || failure?.message || "Deposit belum berhasil dikonfirmasi. Silakan coba lagi dengan data yang sama.";
            saving.value = false;
            return false;
        }
        clearPending(submittedReference);
        depositOpen.value = false;
        await reload();
        saving.value = false;
        return true;
    };

    const openHistory = (month: MaintenanceMonth) => {
        const [selectedYear, selectedMonth] = month.period.split("-").map(Number);
        historyParams.value = { year: selectedYear, month: selectedMonth };
        historyTitle.value = `${month.month_formatted} ${selectedYear}`;
        historyOpen.value = true;
    };

    return {
        year, years, balance, months, loading, error, reload, initialize,
        depositOpen, deposit, note, depositError, saving, pendingDeposit, validDeposit, openDeposit, submitDeposit,
        historyOpen, historyParams, historyTitle, openHistory,
    };
}
