<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, router } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import accounting from "accounting";

const props = defineProps({
    today: {
        type: String,
        default: "",
    },
    today_param: {
        type: String,
        default: "",
    },
    tot_products: {
        type: Number,
        default: 0,
    },
    tot_warehouses: {
        type: Number,
        default: 0,
    },
    tot_purchases: {
        type: Number,
        default: 0,
    },
    tot_sales: {
        type: Number,
        default: 0,
    },
    tot_stock_reductions: {
        type: Number,
        default: 0,
    },
    filters: {
        type: Object,
        default: () => ({
            period: "month",
            month_year: "",
            warehouse_id: null,
            period_label: "",
            comparison_label: "",
        }),
    },
    warehouses: {
        type: Array,
        default: () => [],
    },
    financial: {
        type: Object,
        default: () => ({
            penjualan: 0,
            pengeluaran: 0,
            laba: 0,
            laba_pemilik: 0,
            laba_karyawan: 0,
            days_recorded: 0,
            penjualan_growth_pct: null,
            pengeluaran_growth_pct: null,
            laba_growth_pct: null,
            profit_margin_pct: 0,
            persen_pemilik: 0,
            persen_karyawan: 0,
        }),
    },
    warehouse_summary: {
        type: Object,
        default: () => ({
            tot_products: 0,
            tot_warehouses: 0,
            purchase_total: 0,
            purchase_count: 0,
            purchase_products_period: 0,
            purchase_products_today: 0,
            purchase_growth_pct: null,
            sale_total: 0,
            sale_count: 0,
            sale_products_period: 0,
            sale_products_today: 0,
            sale_growth_pct: null,
            reduction_qty: 0,
            reduction_count: 0,
            reduction_products_period: 0,
            reduction_loss_estimate: 0,
            reduction_products_today: 0,
            reduction_growth_pct: null,
            stock_asset_value: 0,
            stock_health: {
                total_products: 0,
                safe_count: 0,
                low_count: 0,
                out_count: 0,
            },
        }),
    },
    alerts: {
        type: Object,
        default: () => ({
            unrecorded_laba_dates: [],
            low_stock_count: 0,
        }),
    },
    low_stock_products: {
        type: Array,
        default: () => [],
    },
    cashflow_chart: {
        type: Object,
        default: () => ({
            title: "Grafik Keluar Masuk (Nilai Rupiah)",
            categories: [],
            series: {
                pemasukan: [],
                pengeluaran: [],
            },
        }),
    },
    financial_chart: {
        type: Object,
        default: () => ({
            title: "Tren Keuangan",
            categories: [],
            series: {
                penjualan: [],
                pengeluaran: [],
                laba: [],
            },
        }),
    },
    warehouse_breakdown: {
        type: Array,
        default: () => [],
    },
    top_products: {
        type: Object,
        default: () => ({
            fast_moving: [],
            top_reductions: [],
        }),
    },
    recent_activities: {
        type: Array,
        default: () => [],
    },
});

const isLoading = ref(false);
const activeMainChartTab = ref("cashflow"); // 'cashflow' | 'laba'
const activeDetailTab = ref("reductions"); // 'reductions' | 'warehouses'
const activeStockTab = ref("all"); // 'all' | 'out' | 'low'

const selectedPeriod = ref(props.filters?.period || "month");
const selectedWarehouse = ref(
    props.filters?.warehouse_id !== null && props.filters?.warehouse_id !== undefined
        ? String(props.filters.warehouse_id)
        : ""
);

const getCurrentMonthYear = () => {
    const now = new Date();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    return `${m}/${now.getFullYear()}`;
};

const selectedMonthYear = ref(props.filters?.month_year || getCurrentMonthYear());

const monthPickerRef = ref(null);
const mainChartRef = ref(null);
const topBarChartRef = ref(null);
let monthPickerInstance = null;
let monthPickerEl = null;
let isSyncingPicker = false;
let mainChartInstance = null;
let topBarChartInstance = null;

const handleMonthChangeDate = (event) => {
    if (isSyncingPicker) return;
    const val = event?.target?.value;
    if (!val) return;
    selectedMonthYear.value = val;
    selectedPeriod.value = "custom";
    applyFilters();
};

const destroyMonthPicker = () => {
    if (monthPickerEl) {
        monthPickerEl.removeEventListener("changeDate", handleMonthChangeDate);
        monthPickerEl = null;
    }
    if (monthPickerInstance) {
        try {
            monthPickerInstance.destroy();
        } catch (e) {
            // ignore cleanup error
        }
        monthPickerInstance = null;
    }
};

const initMonthPicker = async () => {
    await nextTick();
    destroyMonthPicker();

    if (!monthPickerRef.value || typeof window.Datepicker === "undefined") {
        return;
    }

    monthPickerEl = monthPickerRef.value;
    monthPickerInstance = new window.Datepicker(monthPickerEl, {
        format: "mm/yyyy",
        pickLevel: 1,
        autohide: true,
    });

    if (selectedMonthYear.value) {
        isSyncingPicker = true;
        try {
            monthPickerInstance.setDate(selectedMonthYear.value);
        } finally {
            isSyncingPicker = false;
        }
    }

    monthPickerEl.addEventListener("changeDate", handleMonthChangeDate);
};

watch(
    () => props.filters,
    (newFilters) => {
        if (!newFilters) return;
        selectedPeriod.value = newFilters.period || "month";
        selectedWarehouse.value =
            newFilters.warehouse_id !== null && newFilters.warehouse_id !== undefined
                ? String(newFilters.warehouse_id)
                : "";
        if (newFilters.month_year) {
            selectedMonthYear.value = newFilters.month_year;
            if (monthPickerInstance) {
                isSyncingPicker = true;
                try {
                    monthPickerInstance.setDate(newFilters.month_year);
                } finally {
                    isSyncingPicker = false;
                }
            }
        }
    },
    { deep: true }
);

const applyFilters = () => {
    const query = {
        period: selectedPeriod.value,
    };

    if (selectedPeriod.value === "custom") {
        query.month_year = selectedMonthYear.value || getCurrentMonthYear();
    }

    if (selectedWarehouse.value !== "") {
        query.warehouse_id = selectedWarehouse.value;
    }

    isLoading.value = true;
    router.get(route("dashboard"), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
};

const onPeriodChange = () => {
    applyFilters();
};

const onWarehouseChange = () => {
    applyFilters();
};

const formatRupiah = (value) => {
    const num = Number(value);
    const safe = Number.isFinite(num) ? num : 0;
    return accounting.formatMoney(safe, {
        symbol: "Rp ",
        precision: 0,
        thousand: ".",
        decimal: ",",
    });
};

const formatNumber = (value) => {
    const num = Number(value);
    if (!Number.isFinite(num)) {
        return "0";
    }
    const rounded = Math.round(num * 100) / 100;
    const decimalPart = rounded.toString().split(".")[1];
    const precision = decimalPart && parseInt(decimalPart, 10) !== 0 ? decimalPart.length : 0;
    return accounting.formatMoney(rounded, {
        symbol: "",
        precision,
        thousand: ".",
        decimal: ",",
    });
};

const formatGrowth = (pct) => {
    if (pct === null || pct === undefined || !Number.isFinite(Number(pct))) {
        return null;
    }
    const val = Number(pct);
    if (val > 999) {
        return "+999%+";
    }
    if (val < -999) {
        return "-999%+";
    }
    const prefix = val > 0 ? "+" : "";
    return `${prefix}${val}%`;
};

const formatCompactAxis = (val) => {
    const num = Number(val) || 0;
    if (Math.abs(num) >= 1000000) {
        const jt = num / 1000000;
        return `Rp ${Number.isInteger(jt) ? jt : jt.toFixed(1)} jt`;
    }
    if (Math.abs(num) >= 1000) {
        return `Rp ${Math.round(num / 1000)} rb`;
    }
    return `Rp ${Math.round(num)}`;
};

const hasWarehouseFilter = computed(() => selectedWarehouse.value !== "");

const pemilikSharePct = computed(() => {
    const p = Number(props.financial?.persen_pemilik ?? 0);
    const k = Number(props.financial?.persen_karyawan ?? 0);
    if (p + k > 0) {
        return Math.min(100, Math.max(0, Math.round((p / (p + k)) * 100)));
    }
    const lp = Number(props.financial?.laba_pemilik ?? 0);
    const lk = Number(props.financial?.laba_karyawan ?? 0);
    if (lp + lk > 0) {
        return Math.min(100, Math.max(0, Math.round((lp / (lp + lk)) * 100)));
    }
    return 50;
});

const hasCashflowData = computed(() => {
    const s = props.cashflow_chart?.series;
    if (!s) return false;
    return [...(s.pemasukan || []), ...(s.pengeluaran || [])].some((v) => Number(v) !== 0);
});

const hasFinancialData = computed(() => {
    const s = props.financial_chart?.series;
    if (!s) return false;
    return [...(s.penjualan || []), ...(s.pengeluaran || []), ...(s.laba || [])].some(
        (v) => Number(v) !== 0
    );
});

const activeMainChartHasData = computed(() =>
    activeMainChartTab.value === "cashflow" ? hasCashflowData.value : hasFinancialData.value
);

const activeMainChartTitle = computed(() =>
    activeMainChartTab.value === "cashflow"
        ? props.cashflow_chart?.title || "Grafik Keluar Masuk (Nilai Rupiah)"
        : props.financial_chart?.title || "Tren Keuangan"
);

const hasTopBarData = computed(
    () => Array.isArray(props.top_products?.fast_moving) && props.top_products.fast_moving.length > 0
);

const filteredLowStockProducts = computed(() => {
    const list = props.low_stock_products || [];
    if (activeStockTab.value === "out") {
        return list.filter((item) => item.status === "out");
    }
    if (activeStockTab.value === "low") {
        return list.filter((item) => item.status === "low");
    }
    return list;
});

const destroyMainChart = () => {
    if (mainChartInstance) {
        try {
            mainChartInstance.destroy();
        } catch (e) {
            // ignore cleanup error
        }
        mainChartInstance = null;
    }
};

const destroyTopBarChart = () => {
    if (topBarChartInstance) {
        try {
            topBarChartInstance.destroy();
        } catch (e) {
            // ignore cleanup error
        }
        topBarChartInstance = null;
    }
};

const renderMainChart = async () => {
    await nextTick();
    destroyMainChart();

    if (!mainChartRef.value || typeof window.ApexCharts === "undefined" || !activeMainChartHasData.value) {
        return;
    }

    let options;
    if (activeMainChartTab.value === "cashflow") {
        const categories = props.cashflow_chart?.categories || [];
        const s = props.cashflow_chart?.series || {};
        options = {
            chart: {
                type: "line",
                height: 300,
                toolbar: { show: false },
                fontFamily: "inherit",
            },
            colors: ["#2563eb", "#f97316"],
            stroke: {
                width: [0, 3],
                curve: "smooth",
            },
            plotOptions: {
                bar: {
                    columnWidth: "46%",
                    borderRadius: 4,
                },
            },
            fill: {
                opacity: [0.9, 1],
            },
            markers: {
                size: [0, 4],
                strokeWidth: 2,
                hover: { size: 6 },
            },
            dataLabels: { enabled: false },
            series: [
                {
                    name: "Pemasukan (Rp)",
                    type: "column",
                    data: (s.pemasukan || []).map((v) => Number(v) || 0),
                },
                {
                    name: "Pengeluaran (Rp)",
                    type: "line",
                    data: (s.pengeluaran || []).map((v) => Number(v) || 0),
                },
            ],
            xaxis: {
                categories,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: { style: { fontSize: "11px" } },
            },
            yaxis: {
                labels: {
                    formatter: formatCompactAxis,
                },
            },
            tooltip: {
                theme: "light",
                shared: true,
                intersect: false,
                y: {
                    formatter: (val) => formatRupiah(val),
                },
            },
            legend: {
                position: "top",
                horizontalAlign: "right",
            },
            grid: {
                borderColor: "#eef1f6",
                strokeDashArray: 4,
            },
        };
    } else {
        const categories = props.financial_chart?.categories || [];
        const s = props.financial_chart?.series || {};
        options = {
            chart: {
                type: "area",
                height: 300,
                toolbar: { show: false },
                fontFamily: "inherit",
            },
            colors: ["#2563eb", "#ef4444", "#10b981"],
            dataLabels: { enabled: false },
            stroke: {
                curve: "smooth",
                width: [2.5, 2, 2.5],
            },
            fill: {
                type: "gradient",
                gradient: {
                    shadeIntensity: 1,
                    opacityFrom: 0.24,
                    opacityTo: 0.03,
                    stops: [0, 95, 100],
                },
            },
            series: [
                {
                    name: "Penjualan",
                    data: (s.penjualan || []).map((v) => Number(v) || 0),
                },
                {
                    name: "Pengeluaran",
                    data: (s.pengeluaran || []).map((v) => Number(v) || 0),
                },
                {
                    name: "Laba Bersih",
                    data: (s.laba || []).map((v) => Number(v) || 0),
                },
            ],
            xaxis: {
                categories,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: { style: { fontSize: "11px" } },
            },
            yaxis: {
                labels: {
                    formatter: formatCompactAxis,
                },
            },
            tooltip: {
                theme: "light",
                shared: true,
                intersect: false,
                y: {
                    formatter: (val) => formatRupiah(val),
                },
            },
            legend: {
                position: "top",
                horizontalAlign: "right",
            },
            grid: {
                borderColor: "#eef1f6",
                strokeDashArray: 4,
            },
        };
    }

    mainChartInstance = new window.ApexCharts(mainChartRef.value, options);
    mainChartInstance.render();
};

const renderTopBarChart = async () => {
    await nextTick();
    destroyTopBarChart();

    if (!topBarChartRef.value || typeof window.ApexCharts === "undefined" || !hasTopBarData.value) {
        return;
    }

    const items = props.top_products.fast_moving.slice(0, 10);
    const categories = items.map((item) => item.name);
    const values = items.map((item) => Number(item.total_qty) || 0);
    const maxVal = Math.max(...values, 1);

    const options = {
        chart: {
            type: "bar",
            height: 320,
            toolbar: { show: false },
            fontFamily: "inherit",
        },
        colors: ["#60a5fa"],
        plotOptions: {
            bar: {
                horizontal: true,
                borderRadius: 5,
                barHeight: "58%",
                dataLabels: {
                    position: "top",
                },
            },
        },
        fill: {
            type: "solid",
            opacity: 0.92,
        },
        dataLabels: {
            enabled: true,
            textAnchor: "start",
            offsetX: 18,
            style: {
                colors: ["#334155"],
                fontSize: "11px",
                fontWeight: 600,
            },
            formatter: (val, opt) => {
                const item = items[opt.dataPointIndex];
                const unit = item?.unit ? ` ${item.unit}` : "";
                return `${formatNumber(val)}${unit}`;
            },
        },
        series: [
            {
                name: "Jumlah Keluar",
                data: values,
            },
        ],
        xaxis: {
            categories,
            max: Math.ceil(maxVal * 1.35),
            tickAmount: 5,
            axisBorder: { show: false },
            axisTicks: { show: false },
            labels: {
                formatter: (val) => formatNumber(Math.round(val)),
            },
        },
        yaxis: {
            labels: {
                maxWidth: 140,
                style: {
                    fontSize: "11px",
                    fontWeight: 500,
                },
            },
        },
        tooltip: {
            theme: "light",
            y: {
                formatter: (val, opt) => {
                    const item = items[opt.dataPointIndex];
                    const unit = item?.unit ? ` ${item.unit}` : "";
                    const nominal = item ? ` (${formatRupiah(item.total_amount)})` : "";
                    return `${formatNumber(val)}${unit}${nominal}`;
                },
            },
        },
        grid: {
            borderColor: "#eef1f6",
            strokeDashArray: 4,
            xaxis: { lines: { show: true } },
            yaxis: { lines: { show: false } },
        },
    };

    topBarChartInstance = new window.ApexCharts(topBarChartRef.value, options);
    topBarChartInstance.render();
};

onMounted(() => {
    renderMainChart();
    renderTopBarChart();
    if (selectedPeriod.value === "custom") {
        initMonthPicker();
    }
});

watch(selectedPeriod, (newPeriod) => {
    if (newPeriod === "custom") {
        initMonthPicker();
    } else {
        destroyMonthPicker();
    }
});

watch(
    [() => props.cashflow_chart, () => props.financial_chart, activeMainChartTab],
    () => {
        renderMainChart();
    },
    { deep: true }
);

watch(
    () => props.top_products,
    () => {
        renderTopBarChart();
    },
    { deep: true }
);

onBeforeUnmount(() => {
    destroyMonthPicker();
    destroyMainChart();
    destroyTopBarChart();
});
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="dashboard-page pb-4">
            <!-- Header & Controls -->
            <div class="page-title-box pb-3 pt-3">
                <div class="row align-items-center g-2">
                    <div class="col-lg-4">
                        <h4 class="page-title pb-0 mb-1">Dashboard</h4>
                        <p class="text-muted mb-0 font-12">
                            Manajemen Keluar Masuk Barang Gudang &amp; Laba
                            <span v-if="filters.period_label" class="badge bg-soft-primary text-primary ms-2">
                                {{ filters.period_label }}
                            </span>
                        </p>
                    </div>

                    <div class="col-lg-8">
                        <div class="d-flex flex-wrap align-items-center justify-content-lg-end gap-2">
                            <span class="text-muted font-12 me-1">
                                <i class="ti ti-calendar me-1"></i>Hari ini : <strong class="text-dark">{{ today }}</strong>
                            </span>

                            <select
                                id="dashboardPeriodFilter"
                                class="form-select form-select-sm dash-control"
                                v-model="selectedPeriod"
                                @change="onPeriodChange"
                                aria-label="Pilih Periode"
                            >
                                <option value="today">Hari Ini</option>
                                <option value="7d">Minggu Ini (7 Hari)</option>
                                <option value="month">Bulan Ini</option>
                                <option value="custom">Pilih Bulan</option>
                            </select>

                            <input
                                v-if="selectedPeriod === 'custom'"
                                id="dashboardMonthFilter"
                                ref="monthPickerRef"
                                type="text"
                                readonly
                                class="form-control form-control-sm dash-control-month"
                                :value="selectedMonthYear"
                                placeholder="MM/YYYY"
                                autocomplete="off"
                                aria-label="Pilih Bulan dan Tahun"
                            />

                            <select
                                id="dashboardWarehouseFilter"
                                class="form-select form-select-sm dash-control"
                                v-model="selectedWarehouse"
                                @change="onWarehouseChange"
                                aria-label="Pilih Gudang"
                            >
                                <option value="">Semua Gudang</option>
                                <option
                                    v-for="warehouse in warehouses"
                                    :key="warehouse.id"
                                    :value="String(warehouse.id)"
                                >
                                    {{ warehouse.name }}
                                </option>
                            </select>

                            <div class="dropdown">
                                <button
                                    class="btn btn-sm btn-primary dropdown-toggle"
                                    type="button"
                                    id="quickTxDropdown"
                                    data-bs-toggle="dropdown"
                                    aria-expanded="false"
                                >
                                    <i class="ti ti-plus me-1"></i>Transaksi
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="quickTxDropdown">
                                    <li>
                                        <Link :href="route('purchases.create')" class="dropdown-item">
                                            <i class="ti ti-package text-primary me-2"></i>Pemasukan Baru
                                        </Link>
                                    </li>
                                    <li>
                                        <Link :href="route('sales.create')" class="dropdown-item">
                                            <i class="ti ti-shopping-cart text-warning me-2"></i>Pengeluaran Baru
                                        </Link>
                                    </li>
                                    <li>
                                        <Link :href="route('stock-reduction.create')" class="dropdown-item">
                                            <i class="ti ti-alert-triangle text-danger me-2"></i>Penyusutan Baru
                                        </Link>
                                    </li>
                                    <li><hr class="dropdown-divider" /></li>
                                    <li>
                                        <Link :href="route('laba.create')" class="dropdown-item">
                                            <i class="ti ti-calculator text-success me-2"></i>Input Laba Harian
                                        </Link>
                                    </li>
                                </ul>
                            </div>

                            <div class="dropdown">
                                <button
                                    class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                    type="button"
                                    id="pdfDropdown"
                                    data-bs-toggle="dropdown"
                                    aria-expanded="false"
                                >
                                    <i class="ti ti-file-text me-1"></i>PDF
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="pdfDropdown">
                                    <li>
                                        <a
                                            class="dropdown-item"
                                            :href="route('purchases.laporanPdf', { today: today_param })"
                                            target="_blank"
                                        >
                                            Laporan Pemasukan Hari Ini
                                        </a>
                                    </li>
                                    <li>
                                        <a
                                            class="dropdown-item"
                                            :href="route('sales.laporanPdf', { today: today_param })"
                                            target="_blank"
                                        >
                                            Laporan Pengeluaran Hari Ini
                                        </a>
                                    </li>
                                    <li>
                                        <a
                                            class="dropdown-item"
                                            :href="route('stock-reduction.laporanPdf', { today: today_param })"
                                            target="_blank"
                                        >
                                            Laporan Penyusutan Hari Ini
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <span
                                v-if="isLoading"
                                class="spinner-border spinner-border-sm text-primary"
                                role="status"
                            ></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slim Conditional Alert Banner -->
            <div
                v-if="alerts.unrecorded_laba_dates && alerts.unrecorded_laba_dates.length > 0"
                class="alert alert-warning border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3 mb-3"
                role="alert"
            >
                <div class="font-12">
                    <i class="ti ti-alert-triangle me-1"></i>
                    <strong>Pengingat Laba Harian:</strong>
                    {{ alerts.unrecorded_laba_dates.length }} tanggal (7 hari terakhir) memiliki pengeluaran namun Laba belum dicatat:
                    <span
                        v-for="item in alerts.unrecorded_laba_dates"
                        :key="item.date"
                        class="badge bg-white text-dark border ms-1"
                    >
                        {{ item.label }} ({{ formatRupiah(item.total_pengeluaran) }})
                    </span>
                </div>
                <Link :href="route('laba.create')" class="btn btn-sm btn-warning text-dark fw-semibold">
                    Catat Sekarang
                </Link>
            </div>

            <!-- Row 1: 3 Hero Gradient Cards -->
            <div class="row g-3 mb-3">
                <div class="col-12 col-md-4">
                    <div class="card hero-card hero-blue h-100 mb-0">
                        <div class="card-body position-relative overflow-hidden">
                            <i class="ti ti-package hero-watermark"></i>
                            <p class="hero-label mb-1">PEMASUKAN</p>
                            <h3 class="hero-value num-tabular mb-3">
                                {{ formatNumber(warehouse_summary.purchase_products_period) }} Produk
                            </h3>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span class="hero-sub num-tabular">
                                    Total Nilai: <strong>{{ formatRupiah(warehouse_summary.purchase_total) }}</strong>
                                </span>
                                <span
                                    v-if="formatGrowth(warehouse_summary.purchase_growth_pct) !== null"
                                    class="hero-pill"
                                >
                                    <span
                                        :class="
                                            warehouse_summary.purchase_growth_pct >= 0
                                                ? 'text-success fw-bold'
                                                : 'text-danger fw-bold'
                                        "
                                    >
                                        {{ formatGrowth(warehouse_summary.purchase_growth_pct) }}
                                    </span>
                                    <span class="text-muted ms-1">{{ filters.comparison_label }}</span>
                                </span>
                                <span v-else class="hero-pill text-muted">
                                    {{ warehouse_summary.purchase_count }} transaksi
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <div class="card hero-card hero-orange h-100 mb-0">
                        <div class="card-body position-relative overflow-hidden">
                            <i class="ti ti-shopping-cart hero-watermark"></i>
                            <p class="hero-label mb-1">PENGELUARAN</p>
                            <h3 class="hero-value num-tabular mb-3">
                                {{ formatNumber(warehouse_summary.sale_products_period) }} Produk
                            </h3>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span class="hero-sub num-tabular">
                                    Total Nilai: <strong>{{ formatRupiah(warehouse_summary.sale_total) }}</strong>
                                </span>
                                <span
                                    v-if="formatGrowth(warehouse_summary.sale_growth_pct) !== null"
                                    class="hero-pill"
                                >
                                    <span
                                        :class="
                                            warehouse_summary.sale_growth_pct >= 0
                                                ? 'text-success fw-bold'
                                                : 'text-danger fw-bold'
                                        "
                                    >
                                        {{ formatGrowth(warehouse_summary.sale_growth_pct) }}
                                    </span>
                                    <span class="text-muted ms-1">{{ filters.comparison_label }}</span>
                                </span>
                                <span v-else class="hero-pill text-muted">
                                    {{ warehouse_summary.sale_count }} transaksi
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <div class="card hero-card hero-red h-100 mb-0">
                        <div class="card-body position-relative overflow-hidden">
                            <i class="ti ti-alert-triangle hero-watermark"></i>
                            <p class="hero-label mb-1">PENYUSUTAN</p>
                            <h3 class="hero-value num-tabular mb-3">
                                {{ formatNumber(warehouse_summary.reduction_products_period) }} Produk
                                <small class="hero-unit-sub">({{ formatNumber(warehouse_summary.reduction_qty) }} unit)</small>
                            </h3>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span class="hero-sub num-tabular">
                                    Total Nilai: <strong>{{ formatRupiah(warehouse_summary.reduction_loss_estimate) }}</strong>
                                </span>
                                <span
                                    v-if="formatGrowth(warehouse_summary.reduction_growth_pct) !== null"
                                    class="hero-pill"
                                >
                                    <span
                                        :class="
                                            warehouse_summary.reduction_growth_pct <= 0
                                                ? 'text-success fw-bold'
                                                : 'text-danger fw-bold'
                                        "
                                    >
                                        {{ formatGrowth(warehouse_summary.reduction_growth_pct) }}
                                    </span>
                                    <span class="text-muted ms-1">{{ filters.comparison_label }}</span>
                                </span>
                                <span v-else class="hero-pill text-muted">
                                    {{ warehouse_summary.reduction_count }} kejadian
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 2: Compact Financial & Asset Strip -->
            <div class="row g-3 mb-3">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <p class="text-muted text-uppercase fw-semibold font-11 mb-1">
                                        Total Penjualan
                                        <span v-if="hasWarehouseFilter" class="badge bg-soft-secondary text-muted ms-1">Semua Gudang</span>
                                    </p>
                                    <h5 class="fw-bold num-tabular mb-1">{{ formatRupiah(financial.penjualan) }}</h5>
                                </div>
                                <span class="icon-chip bg-soft-primary text-primary">
                                    <i class="ti ti-cash font-18"></i>
                                </span>
                            </div>
                            <div class="font-11 text-muted mt-1">
                                <span
                                    v-if="formatGrowth(financial.penjualan_growth_pct) !== null"
                                    class="badge me-1"
                                    :class="
                                        financial.penjualan_growth_pct >= 0
                                            ? 'bg-soft-success text-success'
                                            : 'bg-soft-danger text-danger'
                                    "
                                >
                                    {{ formatGrowth(financial.penjualan_growth_pct) }}
                                </span>
                                {{ financial.days_recorded }} hari tercatat
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <p class="text-muted text-uppercase fw-semibold font-11 mb-1">
                                        Total Laba Bersih
                                        <span v-if="hasWarehouseFilter" class="badge bg-soft-secondary text-muted ms-1">Semua Gudang</span>
                                    </p>
                                    <h5
                                        class="fw-bold num-tabular mb-1"
                                        :class="financial.laba < 0 ? 'text-danger' : 'text-success'"
                                    >
                                        {{ formatRupiah(financial.laba) }}
                                    </h5>
                                </div>
                                <span class="icon-chip bg-soft-success text-success">
                                    <i class="ti ti-trending-up font-18"></i>
                                </span>
                            </div>
                            <div class="font-11 text-muted mt-1">
                                <span
                                    v-if="formatGrowth(financial.laba_growth_pct) !== null"
                                    class="badge me-1"
                                    :class="
                                        financial.laba_growth_pct >= 0
                                            ? 'bg-soft-success text-success'
                                            : 'bg-soft-danger text-danger'
                                    "
                                >
                                    {{ formatGrowth(financial.laba_growth_pct) }}
                                </span>
                                Margin {{ financial.profit_margin_pct }}%
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="d-flex justify-content-between align-items-start mb-1">
                                <p class="text-muted text-uppercase fw-semibold font-11 mb-0">
                                    Bagi Hasil ({{ financial.persen_pemilik }}% / {{ financial.persen_karyawan }}%)
                                </p>
                                <Link :href="route('laba.index')" class="font-11 text-primary">Detail</Link>
                            </div>
                            <div class="d-flex justify-content-between font-12 mb-1">
                                <span class="text-muted">Pemilik:</span>
                                <strong class="text-primary num-tabular">{{ formatRupiah(financial.laba_pemilik) }}</strong>
                            </div>
                            <div class="d-flex justify-content-between font-12 mb-2">
                                <span class="text-muted">Karyawan:</span>
                                <strong class="text-info num-tabular">{{ formatRupiah(financial.laba_karyawan) }}</strong>
                            </div>
                            <div class="progress" style="height: 6px">
                                <div
                                    class="progress-bar bg-primary"
                                    role="progressbar"
                                    :style="{ width: pemilikSharePct + '%' }"
                                ></div>
                                <div
                                    class="progress-bar bg-info"
                                    role="progressbar"
                                    :style="{ width: 100 - pemilikSharePct + '%' }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <p class="text-muted text-uppercase fw-semibold font-11 mb-1">Estimasi Nilai Aset Stok</p>
                                    <h5 class="fw-bold num-tabular mb-1">{{ formatRupiah(warehouse_summary.stock_asset_value) }}</h5>
                                </div>
                                <span class="icon-chip bg-soft-secondary text-secondary">
                                    <i class="ti ti-building-warehouse font-18"></i>
                                </span>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-1 font-11">
                                <span class="badge bg-soft-success text-success">
                                    Aman: {{ warehouse_summary.stock_health?.safe_count ?? 0 }}
                                </span>
                                <span class="badge bg-soft-warning text-warning">
                                    Menipis: {{ warehouse_summary.stock_health?.low_count ?? 0 }}
                                </span>
                                <span class="badge bg-soft-danger text-danger">
                                    Habis: {{ warehouse_summary.stock_health?.out_count ?? 0 }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 3: 2 Balanced Charts -->
            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-2.5">
                            <h5 class="card-title mb-0">{{ activeMainChartTitle }}</h5>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Pilih Grafik">
                                <button
                                    type="button"
                                    class="btn"
                                    :class="activeMainChartTab === 'cashflow' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="activeMainChartTab = 'cashflow'"
                                >
                                    Arus Gudang
                                </button>
                                <button
                                    type="button"
                                    class="btn"
                                    :class="activeMainChartTab === 'laba' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="activeMainChartTab = 'laba'"
                                >
                                    Tren Laba
                                </button>
                            </div>
                        </div>
                        <div class="card-body d-flex flex-column justify-content-center">
                            <div v-show="activeMainChartHasData" ref="mainChartRef"></div>
                            <div v-if="!activeMainChartHasData" class="text-center text-muted py-5">
                                <i class="ti ti-chart-bar display-5 d-block mb-2 opacity-50"></i>
                                <p class="mb-2">
                                    {{
                                        activeMainChartTab === "cashflow"
                                            ? "Belum ada transaksi keluar masuk pada periode ini."
                                            : "Belum ada pencatatan laba harian pada periode ini."
                                    }}
                                </p>
                                <Link
                                    :href="activeMainChartTab === 'cashflow' ? route('purchases.create') : route('laba.create')"
                                    class="btn btn-sm btn-primary"
                                >
                                    {{ activeMainChartTab === "cashflow" ? "Catat Pemasukan" : "Input Laba Harian" }}
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-header d-flex align-items-center justify-content-between gap-2 py-2.5">
                            <h5 class="card-title mb-0">Grafik Bar: 10 Barang Paling Banyak Keluar</h5>
                            <Link :href="route('sales.index')" class="btn btn-sm btn-outline-secondary">
                                Lihat Pengeluaran
                            </Link>
                        </div>
                        <div class="card-body d-flex flex-column justify-content-center">
                            <div v-show="hasTopBarData" ref="topBarChartRef"></div>
                            <div v-if="!hasTopBarData" class="text-center text-muted py-5">
                                <i class="ti ti-chart-arrows display-5 d-block mb-2 opacity-50"></i>
                                <p class="mb-0">Belum ada barang keluar pada periode ini.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 4: 2 Balanced Operational Tables -->
            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-2.5">
                            <div class="d-flex align-items-center gap-2">
                                <h5 class="card-title mb-0">Daftar Stok Kosong &amp; Menipis</h5>
                                <span
                                    v-if="alerts.low_stock_count > 0"
                                    class="badge rounded-pill bg-danger"
                                >
                                    {{ alerts.low_stock_count }} Barang
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Filter Status Stok">
                                    <button
                                        type="button"
                                        class="btn"
                                        :class="activeStockTab === 'all' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="activeStockTab = 'all'"
                                    >
                                        Semua
                                    </button>
                                    <button
                                        type="button"
                                        class="btn"
                                        :class="activeStockTab === 'out' ? 'btn-danger' : 'btn-outline-secondary'"
                                        @click="activeStockTab = 'out'"
                                    >
                                        Kosong ({{ warehouse_summary.stock_health?.out_count ?? 0 }})
                                    </button>
                                    <button
                                        type="button"
                                        class="btn"
                                        :class="activeStockTab === 'low' ? 'btn-warning text-dark' : 'btn-outline-secondary'"
                                        @click="activeStockTab = 'low'"
                                    >
                                        Menipis ({{ warehouse_summary.stock_health?.low_count ?? 0 }})
                                    </button>
                                </div>
                                <Link :href="route('products.index')" class="btn btn-sm btn-outline-secondary">
                                    Semua Produk
                                </Link>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div v-if="filteredLowStockProducts.length === 0" class="text-center text-muted py-5 px-3">
                                <i class="ti ti-circle-check display-5 text-success d-block mb-2"></i>
                                <p class="mb-0">
                                    {{
                                        low_stock_products.length === 0
                                            ? "Semua stok produk dalam kondisi aman."
                                            : "Tidak ada produk pada kategori status ini."
                                    }}
                                </p>
                            </div>
                            <div v-else class="table-responsive low-stock-scroll">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3" style="width: 44px">No</th>
                                            <th>Nama Barang</th>
                                            <th class="text-end">Jumlah</th>
                                            <th>Satuan</th>
                                            <th class="text-center">Status</th>
                                            <th class="text-end pe-3">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(item, idx) in filteredLowStockProducts" :key="item.id">
                                            <td class="ps-3 text-muted">{{ idx + 1 }}</td>
                                            <td class="fw-semibold">{{ item.name }}</td>
                                            <td class="text-end num-tabular">
                                                <span :class="item.status === 'out' ? 'text-danger fw-bold' : 'text-warning fw-bold'">
                                                    {{ formatNumber(item.stock) }}
                                                </span>
                                                <small class="text-muted"> / {{ formatNumber(item.min_stock) }}</small>
                                            </td>
                                            <td>{{ item.unit }}</td>
                                            <td class="text-center">
                                                <span
                                                    class="badge rounded-pill"
                                                    :class="item.status === 'out' ? 'bg-danger' : 'bg-warning text-dark'"
                                                >
                                                    {{ item.status === "out" ? "KOSONG" : "MENIPIS" }}
                                                </span>
                                            </td>
                                            <td class="text-end pe-3">
                                                <Link :href="route('purchases.create')" class="btn btn-xs btn-outline-primary">
                                                    + Beli
                                                </Link>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-header d-flex align-items-center justify-content-between gap-2 py-2.5">
                            <h5 class="card-title mb-0">Daftar 10 Barang Paling Banyak Keluar</h5>
                            <Link :href="route('sales.index')" class="btn btn-sm btn-outline-secondary">
                                Detail &rarr;
                            </Link>
                        </div>
                        <div class="card-body p-0">
                            <div
                                v-if="!top_products.fast_moving || top_products.fast_moving.length === 0"
                                class="text-center text-muted py-5 px-3"
                            >
                                <i class="ti ti-package-off display-5 d-block mb-2 opacity-50"></i>
                                <p class="mb-0">Belum ada pengeluaran pada periode ini.</p>
                            </div>
                            <div v-else class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3" style="width: 44px">No</th>
                                            <th>Nama Barang</th>
                                            <th class="text-end">Jumlah</th>
                                            <th>Satuan</th>
                                            <th class="text-end pe-3">Total Harga</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(item, idx) in top_products.fast_moving" :key="item.product_id">
                                            <td class="ps-3 text-muted">{{ idx + 1 }}</td>
                                            <td class="fw-semibold">{{ item.name }}</td>
                                            <td class="text-end num-tabular">{{ formatNumber(item.total_qty) }}</td>
                                            <td>{{ item.unit }}</td>
                                            <td class="text-end pe-3 fw-semibold num-tabular">
                                                {{ formatRupiah(item.total_amount) }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 5: Compact Supporting Details -->
            <div class="row g-3">
                <div class="col-lg-5">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-2.5">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Detail Gudang & Penyusutan">
                                <button
                                    type="button"
                                    class="btn"
                                    :class="activeDetailTab === 'reductions' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="activeDetailTab = 'reductions'"
                                >
                                    Top Penyusutan
                                </button>
                                <button
                                    type="button"
                                    class="btn"
                                    :class="activeDetailTab === 'warehouses' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="activeDetailTab = 'warehouses'"
                                >
                                    Per Gudang
                                </button>
                            </div>
                            <Link
                                :href="activeDetailTab === 'reductions' ? route('stock-reduction.index') : route('warehouses.index')"
                                class="btn btn-sm btn-outline-secondary"
                            >
                                {{ activeDetailTab === "reductions" ? "Detail →" : "Kelola →" }}
                            </Link>
                        </div>
                        <div class="card-body p-0">
                            <template v-if="activeDetailTab === 'reductions'">
                                <div
                                    v-if="!top_products.top_reductions || top_products.top_reductions.length === 0"
                                    class="text-center text-muted py-5 px-3"
                                >
                                    Tidak ada penyusutan pada periode ini.
                                </div>
                                <div v-else class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="ps-3">Produk</th>
                                                <th class="text-end">Qty</th>
                                                <th class="text-end pe-3">Est. Rugi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="item in top_products.top_reductions" :key="item.product_id">
                                                <td class="ps-3">
                                                    <div class="fw-semibold">{{ item.name }}</div>
                                                    <small v-if="item.last_reason" class="text-muted">{{ item.last_reason }}</small>
                                                </td>
                                                <td class="text-end text-warning fw-semibold num-tabular">
                                                    {{ formatNumber(item.total_qty) }} {{ item.unit }}
                                                </td>
                                                <td class="text-end pe-3 text-danger num-tabular">
                                                    {{ formatRupiah(item.estimated_loss) }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>

                            <template v-else>
                                <div v-if="warehouse_breakdown.length === 0" class="text-center text-muted py-5 px-3">
                                    Belum ada data gudang.
                                </div>
                                <div v-else class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="ps-3">Gudang</th>
                                                <th class="text-end">Masuk</th>
                                                <th class="text-end">Keluar</th>
                                                <th class="text-end pe-3">Susut</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="wh in warehouse_breakdown" :key="wh.id">
                                                <td class="ps-3 fw-semibold">{{ wh.name }}</td>
                                                <td class="text-end text-primary num-tabular">{{ formatRupiah(wh.total_purchase) }}</td>
                                                <td class="text-end text-danger num-tabular">{{ formatRupiah(wh.total_sale) }}</td>
                                                <td class="text-end pe-3 num-tabular">{{ formatNumber(wh.total_reduction_qty) }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card dash-card h-100 mb-0">
                        <div class="card-header d-flex align-items-center justify-content-between gap-2 py-2.5">
                            <div>
                                <h5 class="card-title mb-0">Aktivitas Transaksi Terakhir</h5>
                                <small class="text-muted">Gabungan Pemasukan, Pengeluaran, dan Penyusutan terbaru</small>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div v-if="recent_activities.length === 0" class="text-center text-muted py-5 px-3">
                                Belum ada aktivitas transaksi tercatat.
                            </div>
                            <div v-else class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3">Tanggal</th>
                                            <th>Tipe</th>
                                            <th>Gudang</th>
                                            <th class="text-end">Qty</th>
                                            <th class="text-end">Nilai</th>
                                            <th class="text-end pe-3">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="act in recent_activities" :key="act.type + '-' + act.id">
                                            <td class="ps-3">{{ act.date_label }}</td>
                                            <td>
                                                <span
                                                    class="badge"
                                                    :class="{
                                                        'bg-soft-primary text-primary': act.type === 'purchase',
                                                        'bg-soft-danger text-danger': act.type === 'sale',
                                                        'bg-soft-warning text-warning': act.type === 'reduction',
                                                    }"
                                                >
                                                    {{ act.type_label }}
                                                </span>
                                            </td>
                                            <td>{{ act.warehouse_name }}</td>
                                            <td class="text-end num-tabular">
                                                {{ act.qty !== null ? formatNumber(act.qty) : "-" }}
                                            </td>
                                            <td class="text-end fw-semibold num-tabular">
                                                {{ act.amount !== null ? formatRupiah(act.amount) : "-" }}
                                            </td>
                                            <td class="text-end pe-3">
                                                <Link
                                                    :href="route(act.route_name, { id: act.id })"
                                                    class="btn btn-xs btn-soft-dark"
                                                >
                                                    Detail
                                                </Link>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.dashboard-page .d-flex > .btn,
.dashboard-page .d-flex > a.btn {
    flex: 0 0 auto !important;
    width: auto !important;
}

.dashboard-page .dash-control {
    width: auto;
    min-width: 130px;
}

.dashboard-page .dash-control-month {
    width: 108px;
    background-color: #fff;
    cursor: pointer;
    text-align: center;
}

.dashboard-page .dash-card {
    border-radius: 12px;
    border: 1px solid #eef1f6;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}

.dashboard-page .dash-card .card-header {
    background-color: #fff;
    border-bottom: 1px solid #eef1f6;
    border-top-left-radius: 12px;
    border-top-right-radius: 12px;
}

.dashboard-page .num-tabular {
    font-variant-numeric: tabular-nums;
}

.dashboard-page .icon-chip {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.dashboard-page .hero-card {
    border: 0;
    border-radius: 14px;
    color: #ffffff;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.1);
}

.dashboard-page .hero-blue {
    background: linear-gradient(135deg, #1d4ed8 0%, #06b6d4 100%);
}

.dashboard-page .hero-orange {
    background: linear-gradient(135deg, #ea580c 0%, #f59e0b 100%);
}

.dashboard-page .hero-red {
    background: linear-gradient(135deg, #dc2626 0%, #f43f5e 100%);
}

.dashboard-page .hero-label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    opacity: 0.9;
}

.dashboard-page .hero-value {
    font-size: 26px;
    font-weight: 700;
    color: #ffffff;
    line-height: 1.2;
}

.dashboard-page .hero-unit-sub {
    font-size: 13px;
    font-weight: 500;
    opacity: 0.9;
}

.dashboard-page .hero-sub {
    font-size: 12.5px;
    color: rgba(255, 255, 255, 0.95);
}

.dashboard-page .hero-pill {
    display: inline-flex;
    align-items: center;
    background-color: rgba(255, 255, 255, 0.95);
    color: #334155;
    border-radius: 999px;
    padding: 3px 10px;
    font-size: 11px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
}

.dashboard-page .hero-watermark {
    position: absolute;
    right: 14px;
    top: 12px;
    font-size: 56px;
    line-height: 1;
    color: rgba(255, 255, 255, 0.18);
    pointer-events: none;
}

.dashboard-page .table > :not(caption) > * > * {
    padding-top: 0.48rem;
    padding-bottom: 0.48rem;
}

.dashboard-page .low-stock-scroll {
    max-height: 390px;
    overflow-y: auto;
}

.dashboard-page .low-stock-scroll thead th {
    position: sticky;
    top: 0;
    z-index: 1;
    background-color: #f8fafc;
}

.dashboard-page :deep(.apexcharts-tooltip) {
    color: #1e293b !important;
    box-shadow: 0 6px 20px rgba(15, 23, 42, 0.12) !important;
    border: 1px solid #e2e8f0 !important;
}

.dashboard-page :deep(.apexcharts-tooltip-title) {
    background: #f8fafc !important;
    color: #0f172a !important;
    font-weight: 600 !important;
    border-bottom: 1px solid #e2e8f0 !important;
}

.dashboard-page :deep(.apexcharts-tooltip-text),
.dashboard-page :deep(.apexcharts-tooltip-text-y-label),
.dashboard-page :deep(.apexcharts-tooltip-text-y-value) {
    color: #1e293b !important;
}
</style>
