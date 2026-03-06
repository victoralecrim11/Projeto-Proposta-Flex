// ==============================================
// PROPOSTA FLEX - JavaScript Principal
// ==============================================

// ---- Phone mask ----
function maskPhone(input) {
    let v = input.value.replace(/\D/g, '');
    if (v.length > 11) v = v.substring(0, 11);
    if (v.length > 6) {
        v = '(' + v.substring(0, 2) + ') ' + v.substring(2, 7) + '-' + v.substring(7);
    } else if (v.length > 2) {
        v = '(' + v.substring(0, 2) + ') ' + v.substring(2);
    } else if (v.length > 0) {
        v = '(' + v;
    }
    input.value = v;
}

// ---- Money mask ----
function maskMoney(input) {
    let v = input.value.replace(/\D/g, '');
    v = (parseInt(v || '0') / 100).toFixed(2);
    v = v.replace('.', ',');
    v = v.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
    input.value = 'R$ ' + v;
}

function getMoneyValue(input) {
    return parseFloat(input.value.replace('R$ ', '').replace(/\./g, '').replace(',', '.')) || 0;
}

function setMoneyValue(input, value) {
    let v = parseFloat(value || 0).toFixed(2);
    v = v.replace('.', ',');
    v = v.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
    input.value = 'R$ ' + v;
}

// ---- Sidebar toggle (mobile) ----
document.addEventListener('DOMContentLoaded', function () {
    const hamburger = document.getElementById('hamburger');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    if (hamburger && sidebar) {
        hamburger.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            overlay && overlay.classList.toggle('active');
        });
        overlay && overlay.addEventListener('click', function () {
            sidebar.classList.remove('open');
            overlay.classList.remove('active');
        });
    }

    // Apply masks on page load
    document.querySelectorAll('[data-mask="phone"]').forEach(el => {
        el.addEventListener('input', () => maskPhone(el));
        if (el.value) maskPhone(el);
    });

    document.querySelectorAll('[data-mask="money"]').forEach(el => {
        el.addEventListener('input', () => maskMoney(el));
        if (el.value) setMoneyValue(el, el.dataset.value || 0);
    });

    // Auto-dismiss flash messages
    const alerts = document.querySelectorAll('.alert[data-auto-dismiss]');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            alert.style.transition = 'opacity 0.3s';
            setTimeout(() => alert.remove(), 300);
        }, 4000);
    });

    // Modal handlers
    document.querySelectorAll('[data-modal-open]').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.modalOpen;
            document.getElementById(id)?.classList.add('active');
        });
    });

    document.querySelectorAll('[data-modal-close], .modal-overlay').forEach(el => {
        el.addEventListener('click', function (e) {
            if (e.target === this || el.hasAttribute('data-modal-close')) {
                document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));
            }
        });
    });

    // Init datepicker on all date fields
    document.querySelectorAll('[data-mask="date"]').forEach(el => {
        el.setAttribute('autocomplete', 'off');
        el.setAttribute('readonly', 'readonly');
        el.style.cursor = 'pointer';
        el.addEventListener('click', function (e) {
            e.stopPropagation();
            openDatepicker(el);
        });
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') openDatepicker(el);
        });
    });
});

// ============================================================
// DATEPICKER - calendário inline em pt-BR (dd/mm/aaaa)
// ============================================================
(function () {
    const MONTHS_PT = [
        'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'
    ];
    const DAYS_PT = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    let dp = null;   // elemento DOM do picker
    let dpInput = null;   // input atualmente vinculado
    let dpYear = 0;
    let dpMonth = 0;

    // ── Estilos injetados uma vez ──────────────────────────
    const style = document.createElement('style');
    style.textContent = `
    .pf-dp {
        position: absolute;
        z-index: 9999;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 8px 32px rgba(0,0,0,.12);
        padding: 14px;
        width: 272px;
        font-family: 'Poppins', sans-serif;
        font-size: 0.82rem;
        user-select: none;
    }
    .pf-dp-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }
    .pf-dp-nav {
        background: none;
        border: none;
        cursor: pointer;
        padding: 4px 8px;
        border-radius: 6px;
        color: #64748b;
        font-size: 1rem;
        line-height: 1;
        transition: background .15s;
    }
    .pf-dp-nav:hover { background: #f1f5f9; color: #1e40af; }
    .pf-dp-title {
        font-weight: 600;
        font-size: 0.88rem;
        color: #1e293b;
        cursor: pointer;
    }
    .pf-dp-title:hover { color: #2563eb; }
    .pf-dp-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 2px;
    }
    .pf-dp-dow {
        text-align: center;
        font-size: 0.7rem;
        font-weight: 600;
        color: #94a3b8;
        padding: 3px 0 6px;
    }
    .pf-dp-day {
        text-align: center;
        padding: 6px 2px;
        border-radius: 6px;
        cursor: pointer;
        color: #334155;
        transition: background .12s, color .12s;
    }
    .pf-dp-day:hover { background: #eff6ff; color: #2563eb; }
    .pf-dp-day.today { font-weight: 700; color: #2563eb; }
    .pf-dp-day.selected { background: #2563eb; color: #fff !important; }
    .pf-dp-day.other-month { color: #cbd5e1; }
    .pf-dp-day.other-month:hover { background: #f8fafc; color: #94a3b8; }
    .pf-dp-footer {
        margin-top: 10px;
        display: flex;
        justify-content: flex-end;
        gap: 6px;
        border-top: 1px solid #f1f5f9;
        padding-top: 10px;
    }
    .pf-dp-btn {
        font-family: 'Poppins', sans-serif;
        font-size: 0.75rem;
        font-weight: 500;
        padding: 5px 12px;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
        cursor: pointer;
        background: #fff;
        color: #64748b;
        transition: all .15s;
    }
    .pf-dp-btn:hover { background: #f1f5f9; }
    .pf-dp-btn.primary { background: #2563eb; color: #fff; border-color: #2563eb; }
    .pf-dp-btn.primary:hover { background: #1d4ed8; }
    `;
    document.head.appendChild(style);

    // ── Cria ou reutiliza o elemento picker ────────────────
    function ensurePicker() {
        if (!dp) {
            dp = document.createElement('div');
            dp.className = 'pf-dp';
            dp.addEventListener('click', e => e.stopPropagation());
            document.body.appendChild(dp);
        }
        return dp;
    }

    // ── Posiciona o picker abaixo do input ─────────────────
    function positionPicker(input) {
        const rect = input.getBoundingClientRect();
        const scrollY = window.scrollY || document.documentElement.scrollTop;
        const scrollX = window.scrollX || document.documentElement.scrollLeft;
        dp.style.top = (rect.bottom + scrollY + 4) + 'px';
        dp.style.left = (rect.left + scrollX) + 'px';

        // Evita sair da tela pela direita
        requestAnimationFrame(() => {
            const dpRect = dp.getBoundingClientRect();
            if (dpRect.right > window.innerWidth - 8) {
                dp.style.left = (window.innerWidth - dpRect.width - 8 + scrollX) + 'px';
            }
            // Evita sair pela base da tela
            if (dpRect.bottom > window.innerHeight - 8) {
                dp.style.top = (rect.top + scrollY - dpRect.height - 4) + 'px';
            }
        });
    }

    // ── Lê a data atual do input ───────────────────────────
    function parseInputDate(input) {
        const parts = (input.value || '').split('/');
        if (parts.length === 3) {
            const d = parseInt(parts[0]), m = parseInt(parts[1]) - 1, y = parseInt(parts[2]);
            if (!isNaN(d) && !isNaN(m) && !isNaN(y)) return new Date(y, m, d);
        }
        return null;
    }

    // ── Renderiza o calendário ─────────────────────────────
    function renderPicker() {
        const today = new Date();
        const selected = parseInputDate(dpInput);

        const firstDay = new Date(dpYear, dpMonth, 1);
        const lastDay = new Date(dpYear, dpMonth + 1, 0);
        const startDow = firstDay.getDay();   // 0=Dom
        const totalDays = lastDay.getDate();

        // Cabeçalho
        let html = `
        <div class="pf-dp-header">
            <button class="pf-dp-nav" id="pf-prev">&#8249;</button>
            <span class="pf-dp-title">${MONTHS_PT[dpMonth]} ${dpYear}</span>
            <button class="pf-dp-nav" id="pf-next">&#8250;</button>
        </div>
        <div class="pf-dp-grid">`;

        // Dias da semana
        DAYS_PT.forEach(d => { html += `<div class="pf-dp-dow">${d}</div>`; });

        // Dias do mês anterior (cinza)
        const prevLast = new Date(dpYear, dpMonth, 0).getDate();
        for (let i = startDow - 1; i >= 0; i--) {
            const day = prevLast - i;
            const d = new Date(dpYear, dpMonth - 1, day);
            html += `<div class="pf-dp-day other-month" data-ts="${d.getTime()}">${day}</div>`;
        }

        // Dias do mês atual
        for (let day = 1; day <= totalDays; day++) {
            const d = new Date(dpYear, dpMonth, day);
            let cls = 'pf-dp-day';
            if (today.getFullYear() === dpYear && today.getMonth() === dpMonth && today.getDate() === day) cls += ' today';
            if (selected && selected.getFullYear() === dpYear && selected.getMonth() === dpMonth && selected.getDate() === day) cls += ' selected';
            html += `<div class="${cls}" data-ts="${d.getTime()}">${day}</div>`;
        }

        // Dias do mês seguinte (cinza)
        const cellsUsed = startDow + totalDays;
        const remaining = cellsUsed % 7 === 0 ? 0 : 7 - (cellsUsed % 7);
        for (let day = 1; day <= remaining; day++) {
            const d = new Date(dpYear, dpMonth + 1, day);
            html += `<div class="pf-dp-day other-month" data-ts="${d.getTime()}">${day}</div>`;
        }

        html += `</div>
        <div class="pf-dp-footer">
            <button class="pf-dp-btn" id="pf-clear">Limpar</button>
            <button class="pf-dp-btn" id="pf-today">Hoje</button>
        </div>`;

        dp.innerHTML = html;

        // Eventos de navegação
        dp.querySelector('#pf-prev').addEventListener('click', e => {
            e.stopPropagation();
            dpMonth--;
            if (dpMonth < 0) { dpMonth = 11; dpYear--; }
            renderPicker();
        });
        dp.querySelector('#pf-next').addEventListener('click', e => {
            e.stopPropagation();
            dpMonth++;
            if (dpMonth > 11) { dpMonth = 0; dpYear++; }
            renderPicker();
        });

        // Clique em um dia
        dp.querySelectorAll('.pf-dp-day').forEach(cell => {
            cell.addEventListener('click', e => {
                e.stopPropagation();
                const d = new Date(parseInt(cell.dataset.ts));
                selectDate(d);
            });
        });

        // Botão Hoje
        dp.querySelector('#pf-today').addEventListener('click', e => {
            e.stopPropagation();
            selectDate(new Date());
        });

        // Botão Limpar
        dp.querySelector('#pf-clear').addEventListener('click', e => {
            e.stopPropagation();
            dpInput.value = '';
            closePicker();
        });
    }

    // ── Seleciona uma data e fecha ─────────────────────────
    function selectDate(d) {
        const dd = String(d.getDate()).padStart(2, '0');
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const yy = d.getFullYear();
        dpInput.value = `${dd}/${mm}/${yy}`;
        dpInput.dispatchEvent(new Event('change', { bubbles: true }));
        closePicker();
    }

    // ── Abre o picker ──────────────────────────────────────
    window.openDatepicker = function (input) {
        if (dpInput === input && dp && dp.isConnected) {
            closePicker(); return;
        }
        dpInput = input;
        ensurePicker();

        const parsed = parseInputDate(input);
        const ref = parsed || new Date();
        dpYear = ref.getFullYear();
        dpMonth = ref.getMonth();

        renderPicker();
        positionPicker(input);
        dp.style.display = 'block';
    };

    // ── Fecha o picker ─────────────────────────────────────
    function closePicker() {
        if (dp) dp.style.display = 'none';
        dpInput = null;
    }

    // Fecha ao clicar fora
    document.addEventListener('click', () => closePicker());
    // Fecha ao rolar
    window.addEventListener('scroll', () => closePicker(), true);
    // Fecha ao redimensionar
    window.addEventListener('resize', () => closePicker());
})();

// ---- Confirm delete ----
function confirmDelete(url, msg) {
    if (confirm(msg || 'Tem certeza que deseja excluir?')) {
        window.location.href = url;
    }
}

// ---- Proposal items management ----
let itemCount = 0;

function addProposalItem(products) {
    itemCount++;
    const tbody = document.getElementById('items-tbody');
    if (!tbody) return;

    const row = document.createElement('tr');
    row.id = 'item-row-' + itemCount;
    row.innerHTML = `
        <td>
            <select name="items[${itemCount}][product_id]" class="item-product" onchange="fillItemFromProduct(this, ${itemCount}, ${JSON.stringify(products).replace(/"/g, '&quot;')})">
                <option value="">-- Selecione --</option>
                ${products.map(p => `<option value="${p.id}" data-price="${p.price}" data-desc="${escapeHtml(p.description)}">[${p.type === 'produto' ? 'Produto' : 'Serviço'}] ${escapeHtml(p.description)}</option>`).join('')}
            </select>
        </td>
        <td><input type="text" name="items[${itemCount}][description]" id="item-desc-${itemCount}" placeholder="Descrição do item" required /></td>
        <td><input type="number" name="items[${itemCount}][quantity]" id="item-qty-${itemCount}" value="1" min="0.001" step="0.001" style="width:70px" onchange="calcItemTotal(${itemCount})" /></td>
        <td><input type="text" name="items[${itemCount}][unit_price]" id="item-price-${itemCount}" placeholder="R$ 0,00" data-mask="money" onchange="calcItemTotal(${itemCount})" oninput="calcItemTotal(${itemCount})" /></td>
        <td><input type="text" name="items[${itemCount}][total_price]" id="item-total-${itemCount}" placeholder="R$ 0,00" readonly style="background:#f9fafb" /></td>
        <td>
            <button type="button" class="btn btn-danger btn-sm btn-icon" onclick="removeItem(${itemCount})">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>
            </button>
        </td>
    `;
    tbody.appendChild(row);

    // Apply money mask to new fields
    const priceInput = document.getElementById('item-price-' + itemCount);
    if (priceInput) {
        priceInput.addEventListener('input', () => { maskMoney(priceInput); calcItemTotal(itemCount); });
    }
}

function fillItemFromProduct(select, rowId, products) {
    const productId = parseInt(select.value);
    const product = products.find(p => p.id == productId);
    if (product) {
        const descEl = document.getElementById('item-desc-' + rowId);
        const priceEl = document.getElementById('item-price-' + rowId);
        if (descEl) descEl.value = product.description;
        if (priceEl) { setMoneyValue(priceEl, product.price); }
        calcItemTotal(rowId);
    }
}

function calcItemTotal(rowId) {
    const qty = parseFloat(document.getElementById('item-qty-' + rowId)?.value || 0);
    const priceEl = document.getElementById('item-price-' + rowId);
    const totalEl = document.getElementById('item-total-' + rowId);
    if (!priceEl || !totalEl) return;
    const price = getMoneyValue(priceEl);
    const total = qty * price;
    setMoneyValue(totalEl, total);
    updateProposalTotal();
}

function calcItemTotalById(rowId) {
    calcItemTotal(rowId);
}

function removeItem(rowId) {
    document.getElementById('item-row-' + rowId)?.remove();
    updateProposalTotal();
}

function updateProposalTotal() {
    let total = 0;
    document.querySelectorAll('[id^="item-total-"]').forEach(el => {
        total += getMoneyValue(el);
    });
    const totalDisplay = document.getElementById('proposal-total');
    if (totalDisplay) {
        totalDisplay.textContent = 'R$ ' + total.toFixed(2).replace('.', ',').replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
    }
    const totalInput = document.getElementById('total_value_input');
    if (totalInput) totalInput.value = total.toFixed(2);
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}

// Init existing items on edit page
function initExistingItems() {
    document.querySelectorAll('[id^="item-qty-"], [id^="item-price-"]').forEach(el => {
        const match = el.id.match(/item-(?:qty|price)-(\d+)/);
        if (match) {
            el.addEventListener('input', () => {
                if (el.id.startsWith('item-price-')) maskMoney(el);
                calcItemTotal(parseInt(match[1]));
            });
        }
    });
}

document.addEventListener('DOMContentLoaded', initExistingItems);