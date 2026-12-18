<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { ref, onMounted } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import { Modal } from "momentum-modal";
import Swal from "sweetalert2";
import accounting from "accounting";

let datatable;

const setupEventListeners = () => {
    $(document).on("click", ".edit-link", function (e) {
        e.preventDefault();
        const userId = $(this).data("user-id");
        router.get(
            route("products.edit", { id: userId }),
            {},
            { preserveState: true }
        );
    });

    $(document).on("click", ".delete-link", function (e) {
        e.preventDefault();
        const userId = $(this).data("user-id");

        Swal.fire({
            title: "Yakin ingin menghapus?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, delete it!",
            cancelButtonText: "No, cancel!",
            cancelButtonColor: "#d33",
            reverseButtons: true,
        }).then((result) => {
            if (result.isConfirmed) {
                axios
                    .delete(route("products.destroy", { id: userId }))
                    .then((response) => {
                        Swal.fire("Berhasil dihapus!", "", "success");
                        datatable.ajax.reload(null, false);
                    })
                    .catch((error) => {
                        console.error("Failed to delete user:", error);
                    });
            }
        });
    });
};

const formatNumber = (value) => {
    if (value === null || value === undefined || value === "") {
        return "0";
    }
    const decimalPart = value.toString().split(".")[1]; // Mengambil bagian desimal dari nilai
    const precision =
        decimalPart && parseInt(decimalPart) !== 0 ? decimalPart.length : 0; // Menetapkan precision berdasarkan nilai setelah titik desimal
    return accounting.formatMoney(value, {
        symbol: "", // Tidak menampilkan simbol mata uang
        precision: precision, // Menampilkan precision sesuai perhitungan di atas
        thousand: ",", // Menyusun ribuan dengan titik
        decimal: ".", // Menyusun desimal dengan koma
    });
};

const redrawDataTable = () => {
    if (datatable) {
        datatable.ajax.reload(null, false);
    }
};

const loadData = async () => {
    try {
        datatable = $("#datatables").DataTable({
            responsive: true,
            dom:
                "<'row'<'col-3'l><'col-9'f>>" +
                "<'row dt-row'<'col-sm-12'tr>>" +
                "<'row'<'col-4'i><'col-8'p>>",
            language: {
                info: "Page _PAGE_ of _PAGES_",
                lengthMenu: "_MENU_ ",
                search: "",
                searchPlaceholder: "Search..",
            },
            lengthMenu: [
                [10, 50, -1],
                [10, 50, "All"],
            ],
            ajax: {
                url: route("products.loadDatatables"),
            },
            columns: [
                { data: "name" },
                {
                    data: "stock",
                    render: function (data, type, row) {
                        const stockVal = parseFloat(data ?? 0);
                        const minStockVal = parseFloat(row.min_stock ?? 0);
                        const formatted = formatNumber(stockVal);
                        if (stockVal <= 0) {
                            return `<span class="text-danger fw-bold">${formatted}</span>`;
                        }
                        if (stockVal <= minStockVal) {
                            return `<span class="text-warning fw-bold">${formatted}</span>`;
                        }
                        return formatted;
                    },
                },
                {
                    data: "min_stock",
                    render: function (data) {
                        return formatNumber(data ?? 0);
                    },
                },
                { data: "unit" },
                { data: "description" },
                {
                    data: null,
                    render: function (data, type, row) {
                        return `
                            <div class="button-items">
                                <button type="button" class="btn btn-secondary edit-link" data-user-id="${row.id}">Edit</button>
                                <button type="button" class="btn btn-danger delete-link" data-user-id="${row.id}">Hapus</button>
                            </div>
                        `;
                    },
                },
            ],
        });

        setupEventListeners();
    } catch (error) {
        console.error("Gagal memuat data:", error);
    }
};

onMounted(() => {
    loadData();
});
</script>

<template>
    <Head title="Produk" />

    <AuthenticatedLayout>
        <div class="row">
            <div class="col-sm-12">
                <div class="page-title-box">
                    <div class="row">
                        <div class="col align-self-center">
                            <h4 class="page-title pb-md-0">Produk</h4>
                        </div>
                        <!--end col-->
                        <div class="col-auto align-self-center">
                            <ol class="breadcrumb">
                                <li class="breadcrumb-item">
                                    <a href="javascript:void(0);">Dashboard</a>
                                </li>
                                <li class="breadcrumb-item active">Produk</li>
                            </ol>
                        </div>
                        <!--end col-->
                    </div>
                    <!--end row-->
                </div>
                <!--end page-title-box-->
            </div>
            <!--end col-->
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <div class="text-end">
                            <!-- <h5 class="card-title">Periode</h5> -->
                            <Link
                                :href="route('products.create')"
                                :preserve-state="true"
                                class="btn btn-primary"
                                ><i class="fas fa-plus-circle"></i> Tambah</Link
                            >
                        </div>
                    </div>
                    <!--end card-header-->
                    <div class="card-body">
                        <div class="table-responsive">
                            <table
                                class="table table-striped"
                                id="datatables"
                                style="width: 100%"
                            >
                                <thead class="">
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Stock</th>
                                        <th>Min. Stok</th>
                                        <th>Unit</th>
                                        <th>Keterangan</th>
                                        <th style="max-width: 180px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <!-- end col -->
        </div>
        <!-- end row -->

        <Modal :redrawDataTable="redrawDataTable" />
    </AuthenticatedLayout>
</template>
