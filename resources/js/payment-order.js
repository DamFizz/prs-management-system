const money = (n) => 'RM ' + (Math.round(n * 100) / 100).toFixed(2);

/**
 * Shopee-style order picker on the payment page: choose a variant chip in each option group,
 * a quantity, and add more items. The total shown here is only a preview — the server
 * recalculates every price from the category when the receipt is submitted.
 */
function paymentOrder({ base, groups, allowQty, maxItems, maxQty }) {
    const blank = () => ({ sel: groups.map(() => null), qty: 1 });

    return {
        base,
        groups,
        allowQty,
        maxItems,
        maxQty,
        items: [blank()],
        money,

        unit(item) {
            return item.sel.reduce((sum, c, g) => sum + (c === null ? 0 : Number(groups[g].choices[c].price)), Number(base));
        },
        subtotal(item) {
            return this.unit(item) * item.qty;
        },
        get total() {
            return this.items.reduce((sum, item) => sum + this.subtotal(item), 0);
        },
        /**
         * Pick a choice. One that costs extra compared with the others in its group (e.g. 3XL +RM5)
         * gets a short heads-up first, so nobody misses the add-on; Cancel keeps the old pick.
         */
        async pick(item, g, c) {
            if (item.sel[g] === c) return;
            const prices = groups[g].choices.map((x) => Number(x.price));
            const extra = Number(groups[g].choices[c].price) - Math.min(...prices);
            if (g > 0 && extra > 0) {
                const next = item.sel.map((s, i) => (i === g ? c : s));
                const unit = next.every((s) => s !== null) ? next.reduce((sum, s, i) => sum + Number(groups[i].choices[s].price), Number(base)) : null;
                const name = groups[g].choices[c].label;
                const ok = await window.prsConfirm(
                    `${groups[g].name} ${name} ada caj tambahan ${money(extra)}. `
                        + (unit !== null ? `Harga untuk satu item ini jadi ${money(unit)}.` : `Caj ini ditambah pada harga item.`),
                    { ok: 'Okay, faham', tone: 'normal' },
                );
                if (!ok) return;
            }
            item.sel[g] = c;
        },
        complete(item) {
            return item.sel.every((c) => c !== null);
        },
        get ready() {
            return this.items.every((item) => this.complete(item)) && this.total > 0;
        },
        missing(item) {
            const g = item.sel.findIndex((c) => c === null);
            return g === -1 ? '' : 'Choose a ' + groups[g].name.toLowerCase();
        },
        priceTag(g, c) {
            const price = Number(groups[g].choices[c].price);
            if (g === 0 && Number(base) === 0) return money(price);
            return price > 0 ? '+' + money(price) : '';
        },
        add() {
            if (this.items.length < maxItems) this.items.push(blank());
        },
        remove(i) {
            this.items.splice(i, 1);
            if (!this.items.length) this.items.push(blank());
        },
        step(item, delta) {
            item.qty = Math.min(maxQty, Math.max(1, item.qty + delta));
        },
    };
}

/**
 * Option editor on the category form (finance team).
 */
function optionEditor({ groups, template }) {
    return {
        groups: groups.map((g) => ({ name: g.name, choices: g.choices.map((c) => ({ ...c })) })),
        addGroup() {
            if (this.groups.length < 4) this.groups.push({ name: '', choices: [{ label: '', price: 0 }] });
        },
        removeGroup(g) {
            this.groups.splice(g, 1);
        },
        addChoice(g) {
            this.groups[g].choices.push({ label: '', price: 0 });
        },
        removeChoice(g, c) {
            this.groups[g].choices.splice(c, 1);
        },
        async useShirtTemplate() {
            if (this.groups.length && !(await window.prsConfirm('Replace the current options with the shirt template?'))) return;
            this.groups = template.map((g) => ({ name: g.name, choices: g.choices.map((c) => ({ ...c })) }));
            const amount = document.getElementById('amount');
            if (amount) amount.value = '0';
        },
    };
}

export function registerPaymentOrder(Alpine) {
    Alpine.data('paymentOrder', paymentOrder);
    Alpine.data('optionEditor', optionEditor);
}
