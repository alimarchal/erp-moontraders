{{--
    Helpers the Option A and Option B GRN forms add on top of the page's own grnForm():
    line status (error / warning / ok), filters and search, line navigation, totals and the
    check that runs before the form is sent. The calculations themselves stay in grnForm().
--}}
@push('scripts')
    <script>
        function grnLayout(base) {
            const extras = {
                selected: 0,
                lineFilter: 'all',
                lineSearch: '',
                columnSet: 'all',
                productsVersion: 0,
                submitTried: false,
                // Option E steps through details → lines → review; Option G folds the details away.
                wizard: false,
                step: 1,
                headerOpen: true,
                batchFor: null,
                // Option I edits each line in a popup.
                lineModal: false,
                lineModalOpen: false,

                openLine(index) {
                    this.selectLine(index);
                    this.lineModalOpen = true;
                },

                /** Builds the product picker of a line whose popup was just opened. */
                openedLinePicker(index) {
                    if (typeof initializeProductSelect2 === 'function' && document.getElementById('product_' + index)) {
                        initializeProductSelect2(index);
                    }
                },

                /** What each line sends, by field name, for the lines whose popup is not on the page. */
                closedLineValues(item) {
                    const values = {
                        product_id: item.product_id,
                        stock_uom_id: item.stock_uom_id,
                        purchase_uom_id: item.purchase_uom_id,
                        entered_cartons: item.entered_cartons,
                        entered_loose_pieces: item.entered_loose_pieces,
                        rate_per_th: item.rate_per_th,
                        qty_in_purchase_uom: item.qty_in_purchase_uom,
                        uom_conversion_factor: item.uom_conversion_factor,
                        qty_in_stock_uom: item.qty_in_stock_uom,
                        quantity_received: item.quantity_received,
                        quantity_accepted: item.quantity_received,
                        unit_price_per_case: item.unit_price_per_case,
                        extended_value: item.extended_value,
                        discount_value: item.discount_value,
                        fmr_allowance: item.fmr_allowance,
                        discounted_value_before_tax: item.discounted_value_before_tax,
                        sales_tax_value: item.sales_tax_value,
                        excise_duty: item.excise_duty,
                        advance_income_tax: item.advance_income_tax,
                        other_charges: item.other_charges,
                        withholding_tax: item.withholding_tax,
                        total_value_with_taxes: item.total_value_with_taxes,
                        unit_cost: item.unit_cost,
                        selling_price: item.selling_price,
                        promotional_price: item.promotional_price,
                        batch_number: item.batch_number,
                        lot_number: item.lot_number,
                        storage_location: item.storage_location,
                        manufacturing_date: item.manufacturing_date,
                        expiry_date: item.expiry_date,
                        must_sell_before: item.must_sell_before,
                        selling_strategy: item.selling_strategy,
                        priority_order: item.priority_order,
                        quality_status: item.quality_status,
                    };
                    if (this.isInvoiceTotals) {
                        values.units = item.units;
                        values.net_value = item.net_value;
                    }
                    return values;
                },

                /**
                 * Option I keeps only the open line's fields on the page, so before the form is sent every other
                 * line's values are added to it as hidden inputs, under the names its fields would have had.
                 */
                writeClosedLineInputs(form) {
                    if (!this.lineModal) {
                        return;
                    }
                    form.querySelectorAll('input[data-closed-line]').forEach((input) => input.remove());
                    const fragment = document.createDocumentFragment();
                    this.items.forEach((item, index) => {
                        if (this.lineModalOpen && this.selected === index) {
                            return;
                        }
                        Object.entries(this.closedLineValues(item)).forEach(([field, value]) => {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = `items[${index}][${field}]`;
                            input.value = value ?? '';
                            input.dataset.closedLine = '1';
                            fragment.appendChild(input);
                        });
                    });
                    form.appendChild(fragment);
                },

                addLineInModal() {
                    this.addItem();
                    this.$nextTick(() => this.openLine(this.items.length - 1));
                },
                headerVersion: 0,

                init() {
                    if (this.isInvoiceTotals) {
                        this.hydrateInvoiceLines();
                    }

                    // Select2 changes don't reach Alpine, so the folded header summary listens itself.
                    const bump = () => this.headerVersion++;
                    if (window.jQuery) {
                        jQuery(document).on('change', '#supplier_id, #warehouse_id', bump);
                    }
                    document.addEventListener('input', (event) => {
                        if (['receipt_date', 'supplier_invoice_number'].includes(event.target.id)) {
                            bump();
                        }
                    });
                },

                openBatch(index) {
                    this.batchFor = index;
                    this.$nextTick(() => document.getElementById('bn_' + index)?.focus());
                },

                hasBatchDetails(item) {
                    return !!(item.batch_number || item.lot_number || item.storage_location || item.manufacturing_date || item.expiry_date || item.must_sell_before
                        || (item.selling_strategy && item.selling_strategy !== 'fifo') || item.priority_order || (item.quality_status && item.quality_status !== 'approved'));
                },

                batchSummary(item) {
                    if (!this.hasBatchDetails(item)) {
                        return 'Not set · FIFO · approved · batch and lot numbers are made for you';
                    }
                    return [
                        item.batch_number ? 'Batch ' + item.batch_number : '',
                        item.lot_number ? 'Lot ' + item.lot_number : '',
                        item.expiry_date ? 'Expires ' + item.expiry_date : '',
                        item.storage_location || '',
                        (item.selling_strategy || 'fifo').toUpperCase().replace('_', ' '),
                        item.quality_status && item.quality_status !== 'approved' ? item.quality_status : '',
                    ].filter(Boolean).join(' · ');
                },

                clearBatch(item) {
                    Object.assign(item, { batch_number: '', lot_number: '', storage_location: '', manufacturing_date: '', expiry_date: '', must_sell_before: '', selling_strategy: 'fifo', priority_order: null, quality_status: 'approved' });
                },

                goStep(step) {
                    if (step > 1 && (!$('#supplier_id').val() || !$('#warehouse_id').val())) {
                        this.step = 1;
                        window.dispatchEvent(new CustomEvent('open-alert-modal', {
                            detail: { title: 'Choose supplier and warehouse', message: '<p>Pick the supplier and the warehouse first.</p>' }
                        }));
                        return;
                    }
                    this.step = step;
                    this.$nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }));
                },

                headerSummary() {
                    this.headerOpen;
                    this.step;
                    this.headerVersion;
                    const pick = (id) => {
                        const el = document.getElementById(id);
                        return el && el.selectedIndex > 0 ? el.options[el.selectedIndex].text.trim() : '';
                    };
                    const date = document.getElementById('receipt_date')?.value || '';
                    const invoice = document.getElementById('supplier_invoice_number')?.value || '';
                    return [pick('supplier_id') || 'No supplier yet', pick('warehouse_id'), date, invoice ? 'Inv ' + invoice : ''].filter(Boolean).join(' · ');
                },

                // Option A grid columns: the group each belongs to and the column sets it shows in.
                gridColumns: {
                    carton: { group: 'qty', sets: ['all', 'entry'], when: 'carton' },
                    uom: { group: 'qty', sets: ['all', 'entry'] },
                    qtyPurchase: { group: 'qty', sets: ['all', 'entry'] },
                    factor: { group: 'qty', sets: ['all', 'entry'] },
                    qtyStock: { group: 'qty', sets: ['all', 'entry'] },
                    received: { group: 'qty', sets: ['all', 'entry'] },
                    price: { group: 'price', sets: ['all', 'entry'] },
                    extended: { group: 'price', sets: ['all', 'entry'] },
                    discount: { group: 'price', sets: ['all', 'entry'] },
                    fmr: { group: 'price', sets: ['all', 'entry'] },
                    beforeTax: { group: 'price', sets: ['all', 'tax'] },
                    excise: { group: 'tax', sets: ['all', 'tax'] },
                    salesTax: { group: 'tax', sets: ['all', 'tax'] },
                    advanceTax: { group: 'tax', sets: ['all', 'tax'] },
                    other: { group: 'tax', sets: ['all', 'tax'] },
                    withholding: { group: 'tax', sets: ['all', 'tax'], when: 'unilever' },
                    unitCost: { group: 'cost', sets: ['all', 'tax'] },
                    selling: { group: 'cost', sets: ['all', 'entry'] },
                },

                colVisible(key) {
                    const column = this.gridColumns[key];
                    if (!column || !column.sets.includes(this.columnSet)) {
                        return false;
                    }
                    if (column.when === 'carton') {
                        return this.isCartonMode;
                    }
                    if (column.when === 'unilever') {
                        return this.isUnileverPakistan;
                    }
                    return true;
                },

                groupSpan(group) {
                    return Object.keys(this.gridColumns).filter(key => this.gridColumns[key].group === group && this.colVisible(key)).length;
                },

                productOf(item) {
                    this.productsVersion;
                    return (typeof allProducts !== 'undefined' ? allProducts : []).find(p => String(p.id) === String(item.product_id)) || null;
                },

                productLabel(item) {
                    const product = this.productOf(item);
                    if (product) {
                        return product.product_name;
                    }
                    return item.product_id ? 'Product #' + item.product_id : 'New line';
                },

                productCode(item) {
                    const product = this.productOf(item);
                    return product ? product.product_code : '';
                },

                isBlankLine(item) {
                    if (this.isInvoiceTotals) {
                        return !item.product_id && !(parseFloat(item.units) > 0) && !(parseFloat(item.net_value) > 0);
                    }
                    return !item.product_id && !(parseFloat(item.qty_in_stock_uom) > 0) && !(parseFloat(item.unit_price_per_case) > 0);
                },

                lineIssue(item) {
                    if (this.isBlankLine(item)) {
                        return { level: 'new', text: 'Choose a product to start' };
                    }
                    if (!item.product_id) {
                        return { level: 'error', text: 'Choose a product' };
                    }
                    if (this.isInvoiceTotals) {
                        if (!(parseFloat(item.units) > 0)) {
                            return { level: 'error', text: 'Enter the units' };
                        }
                        if (!(parseFloat(item.net_value) > 0)) {
                            return { level: 'error', text: 'Enter the net value' };
                        }
                    } else if (!(parseFloat(item.qty_in_stock_uom) > 0)) {
                        return { level: 'error', text: this.isCartonMode ? 'Enter cartons or loose pieces' : 'Enter a quantity' };
                    }
                    if (!this.isInvoiceTotals && !(parseFloat(item.extended_value) > 0)) {
                        return { level: 'error', text: this.isCartonMode ? 'Enter the rate per TH' : 'Enter the price per case' };
                    }
                    const deductions = (parseFloat(item.discount_value) || 0) + (parseFloat(item.fmr_allowance) || 0);
                    if (deductions > (parseFloat(item.extended_value) || 0)) {
                        return { level: 'error', text: 'Discount and FMR are more than the value' };
                    }
                    if (item.manufacturing_date && item.expiry_date && item.expiry_date < item.manufacturing_date) {
                        return { level: 'error', text: 'Expiry is before the manufacturing date' };
                    }
                    const selling = parseFloat(item.selling_price) || 0;
                    const cost = parseFloat(item.unit_cost) || 0;
                    if (!(selling > 0)) {
                        return { level: 'warning', text: 'No selling price' };
                    }
                    if (cost > 0 && selling < cost) {
                        return { level: 'warning', text: 'Selling price is below the unit cost' };
                    }
                    return { level: 'ok', text: '' };
                },

                get issueCounts() {
                    const counts = { error: 0, warning: 0, new: 0 };
                    this.items.forEach(item => {
                        const level = this.lineIssue(item).level;
                        if (counts[level] !== undefined) {
                            counts[level]++;
                        }
                    });
                    return counts;
                },

                trailingBlankCount() {
                    let count = 0;
                    for (let i = this.items.length - 1; i >= 0 && this.isBlankLine(this.items[i]); i--) {
                        count++;
                    }
                    return count;
                },

                get blockingCount() {
                    const counts = this.issueCounts;
                    const trailing = this.trailingBlankCount();
                    const filled = this.items.length - counts.new;
                    return counts.error + (counts.new - trailing) + (filled === 0 ? 1 : 0);
                },

                lineMatches(item, index) {
                    const level = this.lineIssue(item).level;
                    if (this.lineFilter === 'error' && level !== 'error') {
                        return false;
                    }
                    if (this.lineFilter === 'warning' && level !== 'warning') {
                        return false;
                    }
                    const term = this.lineSearch.trim().toLowerCase();
                    if (!term) {
                        return true;
                    }
                    return String(index + 1) === term
                        || this.productLabel(item).toLowerCase().includes(term)
                        || this.productCode(item).toLowerCase().includes(term);
                },

                lineSummary(item) {
                    const issue = this.lineIssue(item);
                    if (issue.level !== 'ok') {
                        return issue.text;
                    }
                    const pieces = this.formatNumber(item.qty_in_stock_uom);
                    if (this.isInvoiceTotals) {
                        return pieces + ' pcs · ' + this.formatNumber(item.qty_in_purchase_uom) + ' ctn · net ' + this.formatNumber(item.net_value);
                    }
                    if (this.isCartonMode) {
                        return (item.entered_cartons || 0) + ' ctn' + (parseInt(item.entered_loose_pieces) ? ' + ' + item.entered_loose_pieces : '') + ' · ' + pieces + ' pcs';
                    }
                    return this.formatNumber(item.qty_in_purchase_uom) + ' cases · ' + pieces + ' pcs';
                },

                /**
                 * Where a price, discount or tax box sits inside its section: the supplier's column order
                 * (Settings → Suppliers → Edit), ten apart so Extended value can sit right after the price.
                 */
                colOrder(key) {
                    const at = (this.lineColumns || []).findIndex((column) => column.key === key);
                    return (at < 0 ? 50 : at) * 10;
                },

                /**
                 * Puts the amount boxes in the page in the supplier's order (not only on screen), so Tab moves
                 * through them in the order they are seen. Re-run whenever the supplier, so the order, changes.
                 */
                arrangeAmountBoxes(grid) {
                    JSON.stringify(this.lineColumns);
                    this.$nextTick(() => {
                        [...grid.children]
                            .sort((a, b) => (parseFloat(a.style.order) || 0) - (parseFloat(b.style.order) || 0))
                            .forEach((box) => grid.appendChild(box));
                    });
                },

                /** Total cases on the GRN (cartons when the supplier is entered in cartons). */
                totalCases() {
                    return this.sumOf(this.isCartonMode ? 'entered_cartons' : 'qty_in_purchase_uom');
                },

                sumOf(field) {
                    return this.items.reduce((sum, item) => sum + (parseFloat(item[field]) || 0), 0);
                },

                selectLine(index) {
                    this.selected = Math.max(0, Math.min(index, this.items.length - 1));
                    this.$nextTick(() => {
                        const row = document.getElementById('grn-line-row-' + this.selected);
                        if (row) {
                            row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                        }
                        const entryBar = document.getElementById('grn-entry-bar');
                        if (entryBar && entryBar.getBoundingClientRect().top < 0) {
                            entryBar.scrollIntoView({ block: 'start', behavior: 'smooth' });
                        }
                    });
                },

                nextLine() {
                    if (this.selected >= this.items.length - 1) {
                        this.addItem();
                        this.$nextTick(() => this.selectLine(this.items.length - 1));
                        return;
                    }
                    this.selectLine(this.selected + 1);
                },

                prevLine() {
                    this.selectLine(this.selected - 1);
                },

                addLinesAndSelect(count) {
                    const howMany = parseInt(count) || 1;
                    const firstNew = this.items.length;
                    for (let i = 0; i < howMany; i++) {
                        this.addItem();
                    }
                    this.$nextTick(() => this.selectLine(firstNew));
                },

                removeLine(index) {
                    if (this.items.length <= 1) {
                        return;
                    }
                    this.removeItem(index);
                    this.selectLine(Math.min(index, this.items.length - 1));
                },

                jumpToFirstProblem() {
                    const index = this.items.findIndex(item => ['error', 'new'].includes(this.lineIssue(item).level));
                    if (index >= 0) {
                        this.lineFilter = 'all';
                        if (this.wizard) {
                            this.step = 2;
                        }
                        if (this.lineModal) {
                            this.lineModalOpen = true;
                        }
                        this.selectLine(index);
                        const row = document.getElementById('grn-line-row-' + index);
                        if (row) {
                            row.scrollIntoView({ block: 'center', behavior: 'smooth' });
                        }
                    }
                },

                checkBeforeSubmit(event) {
                    this.submitTried = true;
                    const form = event.target;
                    const trailing = this.items.length > 1 ? Math.min(this.trailingBlankCount(), this.items.length - 1) : 0;

                    if (this.blockingCount > 0) {
                        event.preventDefault();
                        this.jumpToFirstProblem();
                        return;
                    }

                    if (this.isInvoiceTotals && this.invoiceMismatch) {
                        event.preventDefault();
                        document.getElementById('invoice_net_payable')?.focus();
                        window.dispatchEvent(new CustomEvent('open-alert-modal', {
                            detail: { title: 'Lines do not match the invoice', message: '<p>' + this.invoiceMismatchText() + '</p>' }
                        }));
                        return;
                    }

                    if (trailing > 0) {
                        // Empty lines at the end are dropped rather than blocking the save; the form
                        // is sent once Alpine has taken their inputs off the page.
                        event.preventDefault();
                        this.items.splice(this.items.length - trailing, trailing);
                        this.selected = 0;
                        this.$nextTick(() => {
                            this.writeClosedLineInputs(form);
                            form.submit();
                        });
                        return;
                    }

                    this.writeClosedLineInputs(form);
                },

                moveDown(event) {
                    const cell = event.target.closest('[data-col]');
                    const row = event.target.closest('[data-row]');
                    if (!cell || !row) {
                        return;
                    }
                    const next = document.querySelector('[data-row="' + (parseInt(row.dataset.row) + 1) + '"] [data-col="' + cell.dataset.col + '"] input');
                    if (next) {
                        next.focus();
                        next.select();
                        return;
                    }
                    this.addItem();
                },
            };

            // Invoice totals (Unilever): lines are entered as units, net value and sales tax; the invoice's FMR,
            // withholding tax and other charges are entered once and split across the lines to the paisa, the
            // same way the server splits them (GrnInvoiceTotalsService), which rebuilds the lines on save.
            const baseCalculateTaxes = base.calculateTaxes;
            const baseCalculateFromPurchaseQty = base.calculateFromPurchaseQty;
            const round2 = (value) => Math.round((parseFloat(value) || 0) * 100) / 100;

            Object.defineProperties(extras, Object.getOwnPropertyDescriptors({
                calculateTaxes(index) {
                    if (this.isInvoiceTotals) {
                        this.splitInvoiceTotals();
                        return;
                    }
                    return baseCalculateTaxes.call(this, index);
                },

                calculateFromPurchaseQty(index) {
                    if (this.isInvoiceTotals) {
                        this.splitInvoiceTotals();
                        return;
                    }
                    return baseCalculateFromPurchaseQty.call(this, index);
                },

                hydrateInvoiceLines() {
                    this.items.forEach((item) => {
                        if (item.units === undefined) {
                            item.units = parseFloat(item.qty_in_stock_uom) || '';
                        }
                        if (item.net_value === undefined) {
                            item.net_value = parseFloat(item.discounted_value_before_tax) || '';
                        }
                    });
                },

                /** Splits a total over weights to the paisa; the shares always add up to the total. */
                allocatePaisa(total, weights) {
                    const cents = Math.round((parseFloat(total) || 0) * 100);
                    const clean = weights.map((weight) => Math.max(0, parseFloat(weight) || 0));
                    const weightSum = clean.reduce((sum, weight) => sum + weight, 0);
                    if (cents === 0 || weightSum <= 0) {
                        return clean.map(() => 0);
                    }
                    const raw = clean.map((weight) => cents * weight / weightSum);
                    const floored = raw.map((share) => Math.floor(share + 1e-9));
                    let left = cents - floored.reduce((sum, share) => sum + share, 0);
                    raw.map((share, index) => index)
                        .sort((a, b) => (raw[b] - floored[b]) - (raw[a] - floored[a]) || a - b)
                        .slice(0, left)
                        .forEach((index) => floored[index]++);
                    return floored.map((share) => share / 100);
                },

                get invoiceFmrRate() {
                    const type = (this.invoiceTypes || []).find((entry) => entry.code === this.invoiceHeader.invoice_type);
                    return type ? parseFloat(type.fmr_rate) : null;
                },

                refreshInvoiceFmr() {
                    const amount = parseFloat(this.invoiceHeader.invoice_amount);
                    if (!this.invoiceHeader.fmr_touched && this.invoiceFmrRate !== null && amount > 0) {
                        this.invoiceHeader.fmr_amount = (Math.round(amount * this.invoiceFmrRate) / 100).toFixed(2);
                    }
                    this.splitInvoiceTotals();
                },

                onInvoiceFmrInput() {
                    this.invoiceHeader.fmr_touched = this.invoiceHeader.fmr_amount !== '' && this.invoiceHeader.fmr_amount !== null;
                    this.splitInvoiceTotals();
                },

                splitInvoiceTotals() {
                    this.hydrateInvoiceLines();
                    const nets = this.items.map((item) => round2(item.net_value));
                    const taxes = this.items.map((item) => round2(item.sales_tax_value));
                    const withTax = nets.map((net, index) => net + taxes[index]);
                    const fmr = this.allocatePaisa(this.invoiceHeader.fmr_amount, nets);
                    const withholding = this.allocatePaisa(this.invoiceHeader.invoice_withholding_tax, withTax);
                    const other = this.allocatePaisa(this.invoiceHeader.invoice_other_charges, withTax);

                    this.items.forEach((item, index) => {
                        const product = this.productOf(item);
                        const factor = parseFloat(product ? product.uom_conversion_factor : item.uom_conversion_factor) || 1;
                        const units = round2(item.units);
                        const cases = units / factor;
                        const extended = round2(nets[index] + fmr[index]);
                        const payable = round2(nets[index] + taxes[index] + other[index] + withholding[index]);

                        Object.assign(item, {
                            uom_conversion_factor: factor,
                            qty_in_purchase_uom: round2(cases),
                            qty_in_stock_uom: units,
                            quantity_received: units,
                            quantity_accepted: units,
                            unit_price_per_case: cases > 0 ? parseFloat((extended / cases).toFixed(6)) : 0,
                            extended_value: extended,
                            discount_value: 0,
                            fmr_allowance: fmr[index],
                            discounted_value_before_tax: nets[index],
                            excise_duty: 0,
                            advance_income_tax: 0,
                            other_charges: other[index],
                            withholding_tax: withholding[index],
                            total_value_with_taxes: payable,
                            unit_cost: units > 0 ? parseFloat(((payable + fmr[index]) / units).toFixed(6)) : 0,
                        });
                        item.total_cost = parseFloat((item.quantity_accepted * item.unit_cost).toFixed(4));
                    });
                },

                get invoiceLinesTotal() {
                    return round2(this.sumOf('net_value') + this.sumOf('sales_tax_value')
                        + round2(this.invoiceHeader.invoice_withholding_tax) + round2(this.invoiceHeader.invoice_other_charges));
                },

                get invoiceDifference() {
                    return round2(this.invoiceLinesTotal - round2(this.invoiceHeader.invoice_net_payable));
                },

                get invoiceMismatch() {
                    return !(parseFloat(this.invoiceHeader.invoice_net_payable) > 0) || Math.abs(this.invoiceDifference) > 1;
                },

                invoiceMismatchText() {
                    if (!(parseFloat(this.invoiceHeader.invoice_net_payable) > 0)) {
                        return 'Enter the net payable printed on the invoice.';
                    }
                    return 'Net value + sales tax + withholding tax + other charges come to ' + this.formatNumber(this.invoiceLinesTotal)
                        + ', but the invoice says ' + this.formatNumber(this.invoiceHeader.invoice_net_payable)
                        + ' (a difference of ' + this.formatNumber(Math.abs(this.invoiceDifference)) + ').';
                },
            }));

            Object.defineProperties(base, Object.getOwnPropertyDescriptors(extras));

            return base;
        }
    </script>
@endpush
