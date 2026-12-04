function outgoingGoodsForm(initialDraft = [], initialProducts = null) {
    return {
        rows: [],
        products: initialProducts || [],
        productsLoading: !initialProducts,
        submitting: false,
        invalidRowIds: [],
        submitConfirmOpen: false,
        leaveConfirmOpen: false,
        pendingNavigation: null,
        draftSaveTimer: null,
        navigationBound: false,
        navigationGuardActive: true,
        beforeUnloadHandler: null,
        linkClickHandler: null,
        popStateHandler: null,
        openProductUid: null,
        productQuery: "",
        productMenuTrigger: null,
        productMenuStyle: "",
        productMenuDocClickHandler: null,
        productMenuRepositionHandler: null,

        init() {
            this.rows = this.normalizeDraft(initialDraft);

            if (this.rows.length === 0) {
                this.addRow();
            }

            if (!initialProducts) {
                this.loadProducts();
            }
            this.bindNavigationGuard();
            this.pushHistoryState();
            this.bindProductMenuListeners();
        },

        bindProductMenuListeners() {
            this.productMenuDocClickHandler = (event) => {
                if (!this.openProductUid) {
                    return;
                }

                if (event.target.closest("[data-product-select]")) {
                    return;
                }

                this.closeProductDropdown();
            };

            this.productMenuRepositionHandler = () => {
                if (this.openProductUid) {
                    this.updateProductMenuPosition();
                }
            };

            document.addEventListener("click", this.productMenuDocClickHandler);
            window.addEventListener("resize", this.productMenuRepositionHandler);
            window.addEventListener("scroll", this.productMenuRepositionHandler, true);

            this.$el.addEventListener("alpine:destroy", () => {
                document.removeEventListener("click", this.productMenuDocClickHandler);
                window.removeEventListener("resize", this.productMenuRepositionHandler);
                window.removeEventListener("scroll", this.productMenuRepositionHandler, true);
            });
        },

        normalizeDraft(draft) {
            if (!Array.isArray(draft) || draft.length === 0) {
                return [];
            }

            return draft.map((row) => ({
                uid: row.uid || crypto.randomUUID(),
                product_id: row.product_id || null,
                product_name: row.product_name || "",
                expired: row.expired || "",
                quantity: row.quantity ?? "",
                kembali_ke_pusat: Boolean(row.kembali_ke_pusat),
            }));
        },

        createRow() {
            return {
                uid: crypto.randomUUID(),
                product_id: null,
                product_name: "",
                expired: "",
                quantity: "",
                kembali_ke_pusat: false,
            };
        },

        addRow() {
            this.rows.push(this.createRow());
            this.scheduleDraftSave();
        },

        removeRow(uid) {
            if (this.rows.length === 1) {
                this.rows = [this.createRow()];
            } else {
                this.rows = this.rows.filter((row) => row.uid !== uid);
            }

            if (this.openProductUid === uid) {
                this.closeProductDropdown();
            }

            this.invalidRowIds = this.invalidRowIds.filter((id) => id !== uid);
            this.scheduleDraftSave();
        },

        async loadProducts() {
            this.productsLoading = true;

            try {
                const response = await fetch("/barang-keluar/products", {
                    headers: {
                        Accept: "application/json",
                    },
                });

                if (!response.ok) {
                    throw new Error("Failed to load products");
                }

                const data = await response.json();
                this.products = data.products || [];
            } catch (error) {
                console.error(error);
                this.products = [];
                this.toast("error", "Gagal", "Produk gagal dimuat.");
            } finally {
                this.productsLoading = false;
            }
        },

        filteredProducts() {
            const term = this.productQuery.trim().toLowerCase();

            if (!term) {
                return this.products;
            }

            return this.products.filter((product) =>
                product.name.toLowerCase().includes(term),
            );
        },

        productBatches(row) {
            const product = this.products.find(
                (item) => item.id === row.product_id,
            );

            return product?.batches || [];
        },

        expiredPlaceholder(row) {
            if (!row.product_id) {
                return "Pilih produk dulu";
            }

            if (this.productBatches(row).length === 0) {
                return "Tidak ada stok";
            }

            return "Pilih tanggal expired";
        },

        stockForRow(row) {
            const batch = this.productBatches(row).find(
                (item) => item.expired === row.expired,
            );

            return batch ? Number(batch.stock) : null;
        },

        reservedExcept(row) {
            return this.rows
                .filter(
                    (other) =>
                        other.uid !== row.uid &&
                        other.product_id === row.product_id &&
                        other.expired &&
                        other.expired === row.expired,
                )
                .reduce(
                    (sum, other) => sum + (Number(other.quantity) || 0),
                    0,
                );
        },

        availableForRow(row) {
            const stock = this.stockForRow(row);

            if (stock === null) {
                return null;
            }

            return Math.max(0, stock - this.reservedExcept(row));
        },

        stockHint(row) {
            const available = this.availableForRow(row);

            if (available === null) {
                return "";
            }

            return `Sisa bisa dikeluarkan: ${available} pcs`;
        },

        toggleProductDropdown(uid, event) {
            if (this.productsLoading) {
                return;
            }

            if (this.openProductUid === uid) {
                this.closeProductDropdown();
                return;
            }

            this.openProductUid = uid;
            this.productQuery = "";
            this.productMenuTrigger = event?.currentTarget || null;
            this.updateProductMenuPosition();

            this.$nextTick(() => {
                this.$refs.productSearchInput?.focus();
            });
        },

        updateProductMenuPosition() {
            if (!this.productMenuTrigger) {
                this.productMenuStyle = "";
                return;
            }

            const rect = this.productMenuTrigger.getBoundingClientRect();

            this.productMenuStyle = [
                `top:${Math.round(rect.bottom + 6)}px`,
                `left:${Math.round(rect.left)}px`,
                `width:${Math.round(rect.width)}px`,
            ].join(";");
        },

        closeProductDropdown() {
            this.openProductUid = null;
            this.productQuery = "";
            this.productMenuTrigger = null;
        },

        openProductRow() {
            return this.rows.find((row) => row.uid === this.openProductUid) || null;
        },

        productLabel(row) {
            return row.product_name || "Pilih produk";
        },

        selectProduct(row, product) {
            if (!row || !product) {
                return;
            }

            const batches = product.batches || [];
            const stillValid = batches.some((batch) => batch.expired === row.expired);

            row.product_id = product.id;
            row.product_name = product.name;

            if (!stillValid) {
                row.expired = batches.length === 1 ? batches[0].expired : "";
            }

            this.closeProductDropdown();
            this.onRowChange();
        },

        onRowChange() {
            this.scheduleDraftSave();
        },

        scheduleDraftSave() {
            clearTimeout(this.draftSaveTimer);

            this.draftSaveTimer = setTimeout(() => {
                this.saveDraft();
            }, 250);
        },

        async saveDraft() {
            if (!this.hasDraft()) {
                return;
            }

            try {
                await fetch("/barang-keluar/draft", {
                    method: "POST",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": this.csrfToken(),
                    },
                    body: JSON.stringify({
                        rows: this.rows,
                    }),
                });
            } catch (error) {
                console.error(error);
            }
        },

        async discardDraft() {
            try {
                await fetch("/barang-keluar/draft", {
                    method: "DELETE",
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": this.csrfToken(),
                    },
                });
            } catch (error) {
                console.error(error);
            }
        },

        hasDraft() {
            if (!this.navigationGuardActive) {
                return false;
            }

            return this.rows.some(
                (row) =>
                    row.product_id ||
                    row.expired ||
                    Number(row.quantity) > 0 ||
                    row.kembali_ke_pusat,
            );
        },

        disableNavigationGuard() {
            this.navigationGuardActive = false;
            clearTimeout(this.draftSaveTimer);

            if (this.beforeUnloadHandler) {
                window.removeEventListener(
                    "beforeunload",
                    this.beforeUnloadHandler,
                );
                this.beforeUnloadHandler = null;
            }

            if (this.linkClickHandler) {
                document.removeEventListener(
                    "click",
                    this.linkClickHandler,
                    true,
                );
                this.linkClickHandler = null;
            }

            if (this.popStateHandler) {
                window.removeEventListener("popstate", this.popStateHandler);
                this.popStateHandler = null;
            }
        },

        async markSubmissionComplete() {
            this.rows = [this.createRow()];
            this.invalidRowIds = [];
            this.closeProductDropdown();
            await this.discardDraft();
            this.disableNavigationGuard();
        },

        bindNavigationGuard() {
            if (this.navigationBound) {
                return;
            }

            this.navigationBound = true;

            this.linkClickHandler = (event) => {
                if (!this.hasDraft()) {
                    return;
                }

                const link = event.target.closest("a[href]");

                if (!link) {
                    return;
                }

                const href = link.getAttribute("href");

                if (
                    !href ||
                    href.startsWith("#") ||
                    href.startsWith("javascript:")
                ) {
                    return;
                }

                const targetUrl = new URL(href, window.location.origin);

                if (targetUrl.pathname === window.location.pathname) {
                    return;
                }

                event.preventDefault();
                this.pendingNavigation = targetUrl.href;
                this.leaveConfirmOpen = true;
            };

            document.addEventListener("click", this.linkClickHandler, true);

            window.addEventListener(
                "app:before-swap",
                () => this.disableNavigationGuard(),
                { once: true },
            );

            this.beforeUnloadHandler = (event) => {
                if (!this.hasDraft()) {
                    return;
                }

                event.preventDefault();
                event.returnValue = "";
            };

            window.addEventListener("beforeunload", this.beforeUnloadHandler);

            this.popStateHandler = () => {
                if (!this.hasDraft()) {
                    return;
                }

                window.__blockAppPopstate = true;
                history.pushState({ outgoingGoodsDraft: true }, "");
                this.pendingNavigation = document.referrer || "/home";
                this.leaveConfirmOpen = true;
            };

            window.addEventListener("popstate", this.popStateHandler);
        },

        pushHistoryState() {
            history.pushState({ outgoingGoodsDraft: true }, "");
        },

        cancelLeave() {
            this.leaveConfirmOpen = false;
            this.pendingNavigation = null;
        },

        async confirmLeaveSave() {
            await this.saveDraft();
            await this.continueNavigation();
        },

        async confirmLeaveDiscard() {
            await this.discardDraft();
            this.rows = [this.createRow()];
            this.disableNavigationGuard();
            await this.continueNavigation();
        },

        async continueNavigation() {
            const target = this.pendingNavigation;
            this.leaveConfirmOpen = false;
            this.pendingNavigation = null;

            if (!target) {
                return;
            }

            this.disableNavigationGuard();

            if (window.appNavigate) {
                window.appNavigate(target);
                return;
            }

            window.location.href = target;
        },

        validateRows() {
            this.invalidRowIds = [];

            this.rows.forEach((row) => {
                const quantity = Number(row.quantity);
                const available = this.availableForRow(row);
                const invalid =
                    !row.product_id ||
                    !row.expired ||
                    !quantity ||
                    quantity <= 0 ||
                    (available !== null && quantity > available);

                if (invalid) {
                    this.invalidRowIds.push(row.uid);
                }
            });

            return this.invalidRowIds.length === 0;
        },

        rowIsInvalid(uid) {
            return this.invalidRowIds.includes(uid);
        },

        quantityIsInvalid(row) {
            if (!this.rowIsInvalid(row.uid)) {
                return false;
            }

            const quantity = Number(row.quantity);
            const available = this.availableForRow(row);

            return (
                !quantity ||
                quantity <= 0 ||
                (available !== null && quantity > available)
            );
        },

        requestSubmit() {
            if (!this.validateRows()) {
                this.toast(
                    "warning",
                    "Validasi",
                    "Lengkapi semua baris dan pastikan jumlah tidak melebihi stok.",
                );
                return;
            }

            this.submitConfirmOpen = true;
        },

        async processSubmit() {
            if (this.submitting) {
                return;
            }

            if (!this.validateRows()) {
                this.submitConfirmOpen = false;
                return;
            }

            this.submitting = true;

            try {
                const payload = {
                    rows: this.rows.map((row) => ({
                        product_id: row.product_id,
                        expired: row.expired,
                        quantity: Number(row.quantity),
                        kembali_ke_pusat: Boolean(row.kembali_ke_pusat),
                    })),
                };

                const response = await fetch("/barang-keluar", {
                    method: "POST",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": this.csrfToken(),
                    },
                    body: JSON.stringify(payload),
                });

                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.toast(
                        "error",
                        "Validasi",
                        this.validationMessage(data),
                    );
                    return;
                }

                this.submitConfirmOpen = false;
                this.toast(
                    "success",
                    "Berhasil",
                    "Barang keluar berhasil diproses.",
                );

                await this.markSubmissionComplete();

                const target = data.redirect || "/barang-keluar/history";

                if (window.appNavigate) {
                    window.appNavigate(target, { replace: true });
                    return;
                }

                window.location.replace(target);
                return;
            } catch (error) {
                console.error(error);
                this.toast(
                    "error",
                    "Gagal",
                    "Barang keluar gagal diproses.",
                );
            } finally {
                this.submitting = false;
            }
        },

        validationMessage(data) {
            const errors = data?.errors || {};

            for (const value of Object.values(errors)) {
                if (Array.isArray(value) && value[0]) {
                    return value[0];
                }

                if (typeof value === "string" && value) {
                    return value;
                }
            }

            return data?.message || "Periksa kembali data barang keluar.";
        },

        csrfToken() {
            return (
                document.querySelector('meta[name="csrf-token"]')?.content || ""
            );
        },

        toast(type, title, message) {
            window.dispatchEvent(
                new CustomEvent("toast", {
                    detail: { type, title, message },
                }),
            );
        },
    };
}
