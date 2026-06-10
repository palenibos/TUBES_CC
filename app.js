/**
 * CatatKeu - Personal Finance Tracker Logic
 * Enhanced with PHP API backend (api.php) and SQL Server DB support.
 * Features a graceful fallback to LocalStorage if run via file:// protocol.
 */

// Initialize default state
const DEFAULT_CATEGORIES = [
    { id: 'cat-makanan', name: 'Makanan & Minuman', icon: '🍔', color: '#f59e0b' },
    { id: 'cat-belanja', name: 'Belanja', icon: '🛍️', color: '#ec4899' },
    { id: 'cat-gaji', name: 'Gaji & Pendapatan', icon: '💼', color: '#10b981' },
    { id: 'cat-transport', name: 'Transportasi', icon: '🚗', color: '#3b82f6' },
    { id: 'cat-hiburan', name: 'Hiburan', icon: '🎬', color: '#8b5cf6' },
    { id: 'cat-tagihan', name: 'Tagihan & Listrik', icon: '⚡', color: '#f43f5e' }
];

function formatDateISO(dateObj) {
    const year = dateObj.getFullYear();
    const month = String(dateObj.getMonth() + 1).padStart(2, '0');
    const day = String(dateObj.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getSeedTransactions() {
    return [];
}

class FinanceApp {
    constructor() {
        this.transactions = [];
        this.categories = [];
        
        // Navigation / routing state
        this.currentView = 'dashboard';
        
        // Pagination state
        this.currentPage = 1;
        this.itemsPerPage = 10;
        
        // Connection Mode (true if running on web server, false if directly opening html file)
        this.isOnline = (window.location.protocol !== 'file:');
        
        // Filter state
        this.filters = {
            search: '',
            type: 'all',
            category: 'all',
            period: 'all',
            startDate: '',
            endDate: ''
        };
        
        // Modal state variables
        this.transactionToDelete = null;
        
        // Chart.js references
        this.charts = {
            dashboardFlow: null,
            reportTrend: null,
            reportCategories: null
        };
    }

    async init() {
        // Setup base event listeners
        this.setupNavigation();
        this.setupFormToggles();
        this.setupModalListeners();
        this.setupFilterListeners();
        this.setupCRUDListeners();
        
        // Load database or local storage state
        await this.loadState();
        
        // Render current view
        this.switchView('dashboard');
        
        // Set default date in form inputs to today
        document.getElementById('trans-date-input').value = formatDateISO(new Date());
    }

    async loadState() {
        if (window.phpDbError) {
            console.error('PHP Database Error:', window.phpDbError);
            this.isOnline = false;
            this.loadLocalStorage();
            return;
        }

        if (window.phpCategories && window.phpTransactions) {
            this.categories = window.phpCategories;
            this.transactions = window.phpTransactions;
            return;
        }

        if (this.isOnline) {
            try {
                const [resCats, resTxs] = await Promise.all([
                    fetch('api.php?action=categories'),
                    fetch('api.php?action=transactions')
                ]);
                
                if (!resCats.ok || !resTxs.ok) {
                    const errorData = !resCats.ok ? await resCats.json() : await resTxs.json();
                    throw new Error(errorData.error || 'Server error.');
                }
                
                this.categories = await resCats.json();
                this.transactions = await resTxs.json();
            } catch (err) {
                console.error('API Error, falling back to LocalStorage:', err);
                this.isOnline = false;
                this.loadLocalStorage();
            }
        } else {
            this.loadLocalStorage();
        }
    }

    loadLocalStorage() {
        const storedTransactions = localStorage.getItem('catatkeu_transactions');
        const storedCategories = localStorage.getItem('catatkeu_categories');
        
        if (storedCategories) {
            this.categories = JSON.parse(storedCategories);
        } else {
            this.categories = [...DEFAULT_CATEGORIES];
            localStorage.setItem('catatkeu_categories', JSON.stringify(this.categories));
        }

        if (storedTransactions) {
            this.transactions = JSON.parse(storedTransactions);
        } else {
            this.transactions = getSeedTransactions();
            localStorage.setItem('catatkeu_transactions', JSON.stringify(this.transactions));
        }
    }

    async saveTransactionState(tx, isNew = false) {
        if (this.isOnline) {
            try {
                const url = isNew ? 'api.php?action=transactions' : `api.php?action=transactions&id=${tx.id}`;
                const method = isNew ? 'POST' : 'PUT';
                const response = await fetch(url, {
                    method,
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(tx)
                });
                
                if (!response.ok) {
                    const err = await response.json();
                    throw new Error(err.error || 'Gagal menyimpan transaksi ke database.');
                }
                return true;
            } catch (err) {
                this.showToast(err.message, 'danger');
                return false;
            }
        } else {
            if (isNew) {
                this.transactions.unshift(tx);
            } else {
                const index = this.transactions.findIndex(t => t.id === tx.id);
                if (index !== -1) this.transactions[index] = tx;
            }
            localStorage.setItem('catatkeu_transactions', JSON.stringify(this.transactions));
            return true;
        }
    }

    async deleteTransactionState(id) {
        if (this.isOnline) {
            try {
                const response = await fetch(`api.php?action=transactions&id=${id}`, { method: 'DELETE' });
                if (!response.ok) {
                    const err = await response.json();
                    throw new Error(err.error || 'Gagal menghapus transaksi.');
                }
                return true;
            } catch (err) {
                this.showToast(err.message, 'danger');
                return false;
            }
        } else {
            this.transactions = this.transactions.filter(t => t.id !== id);
            localStorage.setItem('catatkeu_transactions', JSON.stringify(this.transactions));
            return true;
        }
    }

    async saveCategoryState(cat) {
        if (this.isOnline) {
            try {
                const response = await fetch('api.php?action=categories', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(cat)
                });
                if (!response.ok) {
                    const err = await response.json();
                    throw new Error(err.error || 'Gagal menyimpan kategori ke database.');
                }
                return true;
            } catch (err) {
                this.showToast(err.message, 'danger');
                return false;
            }
        } else {
            this.categories.push(cat);
            localStorage.setItem('catatkeu_categories', JSON.stringify(this.categories));
            return true;
        }
    }

    async deleteCategoryState(id) {
        if (this.isOnline) {
            try {
                const response = await fetch(`api.php?action=categories&id=${id}`, { method: 'DELETE' });
                if (!response.ok) {
                    const err = await response.json();
                    throw new Error(err.error || 'Gagal menghapus kategori.');
                }
                return true;
            } catch (err) {
                this.showToast(err.message, 'danger');
                return false;
            }
        } else {
            this.categories = this.categories.filter(c => c.id !== id);
            localStorage.setItem('catatkeu_categories', JSON.stringify(this.categories));
            return true;
        }
    }

    // Navigation and Tab Switching
    setupNavigation() {
        const menuItems = document.querySelectorAll('.sidebar-menu .menu-item');
        menuItems.forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const view = item.getAttribute('data-view');
                this.switchView(view);
            });
        });

        const hash = window.location.hash.replace('#', '');
        const validViews = ['dashboard', 'transactions', 'reports', 'categories'];
        if (validViews.includes(hash)) {
            this.switchView(hash);
        }
    }

    switchView(viewName) {
        this.currentView = viewName;
        window.location.hash = viewName;
        
        document.querySelectorAll('.sidebar-menu .menu-item').forEach(item => {
            if (item.getAttribute('data-view') === viewName) {
                item.classList.add('active');
            } else {
                item.classList.remove('active');
            }
        });
        
        document.querySelectorAll('.view-section').forEach(section => {
            if (section.id === `${viewName}-view`) {
                section.classList.add('active');
            } else {
                section.classList.remove('active');
            }
        });
        
        const titleMap = {
            'dashboard': 'Dashboard Ringkasan',
            'transactions': 'Daftar Transaksi',
            'reports': 'Laporan & Statistik Keuangan',
            'categories': 'Manajemen Kategori'
        };
        document.getElementById('current-view-title').textContent = titleMap[viewName] || 'Dashboard';
        
        this.renderActiveView();
    }

    renderActiveView() {
        this.populateCategoryDropdowns();
        
        switch (this.currentView) {
            case 'dashboard':
                this.renderDashboard();
                break;
            case 'transactions':
                this.renderTransactions();
                break;
            case 'reports':
                this.renderReports();
                break;
            case 'categories':
                this.renderCategories();
                break;
        }
    }

    // Form inputs and toggle radios styling
    setupFormToggles() {
        const lblIncome = document.getElementById('lbl-type-income');
        const lblExpense = document.getElementById('lbl-type-expense');
        const radioIncome = document.getElementById('type-income');
        const radioExpense = document.getElementById('type-expense');

        radioIncome.addEventListener('change', () => {
            lblIncome.className = 'active-income';
            lblExpense.className = '';
        });

        radioExpense.addEventListener('change', () => {
            lblIncome.className = '';
            lblExpense.className = 'active-expense';
        });
    }

    setupModalListeners() {
        const modalTrans = document.getElementById('modal-transaction');
        const modalCat = document.getElementById('modal-category');
        const modalDelete = document.getElementById('modal-delete-confirm');

        document.getElementById('btn-add-transaction-trigger').addEventListener('click', () => {
            this.openTransactionModal();
        });

        document.getElementById('btn-add-category-trigger').addEventListener('click', () => {
            this.openCategoryModal();
        });

        document.getElementById('btn-close-transaction-modal').addEventListener('click', () => this.closeModal('modal-transaction'));
        document.getElementById('btn-cancel-transaction').addEventListener('click', () => this.closeModal('modal-transaction'));

        document.getElementById('btn-close-category-modal').addEventListener('click', () => this.closeModal('modal-category'));
        document.getElementById('btn-cancel-category').addEventListener('click', () => this.closeModal('modal-category'));

        document.getElementById('btn-close-delete-modal').addEventListener('click', () => this.closeModal('modal-delete-confirm'));
        document.getElementById('btn-cancel-delete').addEventListener('click', () => this.closeModal('modal-delete-confirm'));

        window.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal-overlay')) {
                this.closeModal(e.target.id);
            }
        });
    }

    openModal(id) {
        document.getElementById(id).classList.add('show');
    }

    closeModal(id) {
        document.getElementById(id).classList.remove('show');
        if (id === 'modal-transaction') {
            document.getElementById('form-transaction').reset();
            document.getElementById('trans-id').value = '';
            document.getElementById('modal-transaction-title').textContent = 'Tambah Transaksi';
            document.getElementById('type-income').checked = true;
            document.getElementById('lbl-type-income').className = 'active-income';
            document.getElementById('lbl-type-expense').className = '';
            document.getElementById('trans-date-input').value = formatDateISO(new Date());
        } else if (id === 'modal-category') {
            document.getElementById('form-category').reset();
            document.getElementById('cat-color-input').value = '#6366f1';
        }
    }

    populateCategoryDropdowns() {
        const filterCatSelect = document.getElementById('filter-category');
        const formCatSelect = document.getElementById('trans-category-input');
        
        const currentFilterVal = filterCatSelect.value;
        const currentFormVal = formCatSelect.value;

        filterCatSelect.innerHTML = '<option value="all">Semua Kategori</option>';
        formCatSelect.innerHTML = '<option value="" disabled selected>Pilih Kategori...</option>';

        this.categories.forEach(cat => {
            const opt1 = document.createElement('option');
            opt1.value = cat.id;
            opt1.textContent = `${cat.icon} ${cat.name}`;
            filterCatSelect.appendChild(opt1);

            const opt2 = document.createElement('option');
            opt2.value = cat.id;
            opt2.textContent = `${cat.icon} ${cat.name}`;
            formCatSelect.appendChild(opt2);
        });

        if ([...filterCatSelect.options].some(o => o.value === currentFilterVal)) {
            filterCatSelect.value = currentFilterVal;
        }
        if ([...formCatSelect.options].some(o => o.value === currentFormVal)) {
            formCatSelect.value = currentFormVal;
        }
    }

    // CRUD: Transactions
    openTransactionModal(editId = null) {
        this.populateCategoryDropdowns();
        
        if (editId) {
            const tx = this.transactions.find(t => t.id === editId);
            if (!tx) return;

            document.getElementById('modal-transaction-title').textContent = 'Edit Transaksi';
            document.getElementById('trans-id').value = tx.id;
            
            if (tx.type === 'income') {
                document.getElementById('type-income').checked = true;
                document.getElementById('lbl-type-income').className = 'active-income';
                document.getElementById('lbl-type-expense').className = '';
            } else {
                document.getElementById('type-expense').checked = true;
                document.getElementById('lbl-type-income').className = '';
                document.getElementById('lbl-type-expense').className = 'active-expense';
            }

            document.getElementById('trans-amount-input').value = tx.amount;
            document.getElementById('trans-category-input').value = tx.categoryId;
            
            let formattedDate = tx.date;
            if (tx.date && tx.date.includes('T')) {
                formattedDate = tx.date.split('T')[0];
            }
            document.getElementById('trans-date-input').value = formattedDate;
            document.getElementById('trans-note-input').value = tx.note || '';
        }

        this.openModal('modal-transaction');
    }

    setupCRUDListeners() {
        // Form Transaction Submit
        document.getElementById('form-transaction').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const id = document.getElementById('trans-id').value;
            const type = document.querySelector('input[name="trans-type"]:checked').value;
            const amount = parseInt(document.getElementById('trans-amount-input').value, 10);
            const categoryId = document.getElementById('trans-category-input').value;
            const date = document.getElementById('trans-date-input').value;
            const note = document.getElementById('trans-note-input').value.trim();

            if (isNaN(amount) || amount <= 0) {
                this.showToast('Nominal transaksi harus lebih besar dari 0!', 'warning');
                return;
            }

            if (!categoryId) {
                this.showToast('Silakan pilih kategori!', 'warning');
                return;
            }

            let success = false;
            if (id) {
                // Edit
                const txData = { id, type, amount, categoryId, date, note };
                success = await this.saveTransactionState(txData, false);
                if (success) {
                    await this.loadState();
                    this.showToast('Transaksi berhasil diperbarui.');
                }
            } else {
                // Add
                const newTx = {
                    id: 't-' + Date.now(),
                    type,
                    amount,
                    categoryId,
                    date,
                    note
                };
                success = await this.saveTransactionState(newTx, true);
                if (success) {
                    await this.loadState();
                    this.showToast('Transaksi baru ditambahkan.');
                }
            }

            if (success) {
                this.closeModal('modal-transaction');
                this.renderActiveView();
            }
        });

        // Form Category Submit
        document.getElementById('form-category').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const name = document.getElementById('cat-name-input').value.trim();
            const icon = document.getElementById('cat-icon-input').value.trim();
            const color = document.getElementById('cat-color-input').value;

            const id = 'cat-' + name.toLowerCase().replace(/[^a-z0-9]/g, '-');
            
            if (this.categories.some(c => c.id === id || c.name.toLowerCase() === name.toLowerCase())) {
                this.showToast('Kategori dengan nama tersebut sudah ada!', 'warning');
                return;
            }

            const newCat = { id, name, icon, color };
            const success = await this.saveCategoryState(newCat);
            
            if (success) {
                await this.loadState();
                this.closeModal('modal-category');
                this.showToast('Kategori baru berhasil ditambahkan.');
                this.renderActiveView();
            }
        });

        // Confirm Delete Transaction
        document.getElementById('btn-confirm-delete').addEventListener('click', async () => {
            if (this.transactionToDelete) {
                const success = await this.deleteTransactionState(this.transactionToDelete);
                if (success) {
                    await this.loadState();
                    this.closeModal('modal-delete-confirm');
                    this.showToast('Transaksi berhasil dihapus.');
                    this.transactionToDelete = null;
                    this.renderActiveView();
                }
            }
        });
    }

    openCategoryModal() {
        this.openModal('modal-category');
    }

    triggerDeleteTransaction(id) {
        this.transactionToDelete = id;
        this.openModal('modal-delete-confirm');
    }

    async deleteCategory(id) {
        const inUse = this.transactions.some(t => t.categoryId === id);
        if (inUse) {
            this.showToast('Kategori tidak bisa dihapus karena sedang digunakan oleh transaksi lain!', 'warning');
            return;
        }

        const success = await this.deleteCategoryState(id);
        if (success) {
            await this.loadState();
            this.showToast('Kategori telah dihapus.');
            this.renderActiveView();
        }
    }

    formatRupiah(number) {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0
        }).format(number);
    }

    showToast(message, type = 'success') {
        const toastContainer = document.getElementById('toast-container');
        
        const toast = document.createElement('div');
        toast.className = 'glass-card';
        toast.style.padding = '12px 20px';
        toast.style.borderRadius = '12px';
        toast.style.fontSize = '0.875rem';
        toast.style.fontWeight = '600';
        toast.style.boxShadow = '0 10px 25px rgba(0,0,0,0.3)';
        toast.style.display = 'flex';
        toast.style.alignItems = 'center';
        toast.style.gap = '10px';
        toast.style.minWidth = '280px';
        toast.style.animation = 'slideInToast 0.3s ease forwards';
        
        let iconHtml = '';
        if (type === 'success') {
            toast.style.borderLeft = '4px solid var(--color-income)';
            iconHtml = `<span style="color: var(--color-income);">✔</span>`;
        } else if (type === 'warning') {
            toast.style.borderLeft = '4px solid var(--color-warning)';
            iconHtml = `<span style="color: var(--color-warning);">⚠</span>`;
        } else {
            toast.style.borderLeft = '4px solid var(--color-expense)';
            iconHtml = `<span style="color: var(--color-expense);">✖</span>`;
        }
        
        toast.innerHTML = `${iconHtml} <span>${message}</span>`;
        toastContainer.appendChild(toast);
        
        setTimeout(() => {
            toast.style.animation = 'slideOutToast 0.3s ease forwards';
            setTimeout(() => {
                toast.remove();
            }, 300);
        }, 4000);
    }

    calculateSummary(filteredTransactions = this.transactions) {
        let totalIncome = 0;
        let totalExpense = 0;

        filteredTransactions.forEach(t => {
            if (t.type === 'income') {
                totalIncome += t.amount;
            } else {
                totalExpense += t.amount;
            }
        });

        const totalBalance = totalIncome - totalExpense;

        return {
            totalIncome,
            totalExpense,
            totalBalance
        };
    }

    // 1. RENDERING: DASHBOARD
    renderDashboard() {
        const now = new Date();
        const startOfMonth = new Date(now.getFullYear(), now.getMonth(), 1);
        const endOfMonth = new Date(now.getFullYear(), now.getMonth() + 1, 0);

        const thisMonthTx = this.transactions.filter(t => {
            const tDate = new Date(t.date);
            return tDate >= startOfMonth && tDate <= endOfMonth;
        });

        const allSummary = this.calculateSummary(this.transactions);
        const monthSummary = this.calculateSummary(thisMonthTx);

        document.getElementById('sum-balance').textContent = this.formatRupiah(allSummary.totalBalance);
        document.getElementById('sum-income').textContent = this.formatRupiah(monthSummary.totalIncome);
        document.getElementById('sum-expense').textContent = this.formatRupiah(monthSummary.totalExpense);

        const balanceEl = document.getElementById('sum-balance');
        if (allSummary.totalBalance < 0) {
            balanceEl.style.color = 'var(--color-expense)';
        } else {
            balanceEl.style.color = '';
        }

        // Connection warning banner removed as requested

        const recentContainer = document.getElementById('dashboard-recent-list');
        recentContainer.innerHTML = '';

        if (this.transactions.length === 0) {
            recentContainer.innerHTML = `
                <div class="empty-state">
                    <div class="empty-state-title">Belum Ada Transaksi</div>
                    <div class="empty-state-desc">Masukkan transaksi pertama Anda dengan menekan tombol di kanan atas.</div>
                </div>
            `;
        } else {
            const recentTx = this.transactions.slice(0, 5);
            recentTx.forEach(tx => {
                const cat = this.categories.find(c => c.id === tx.categoryId) || { icon: '💰', name: 'Lainnya', color: '#64748b' };
                const dateFormatted = this.formatDisplayDate(tx.date);

                const item = document.createElement('div');
                item.className = 'transaction-item';
                item.innerHTML = `
                    <div class="trans-details">
                        <div class="trans-icon" style="background-color: ${cat.color}15; color: ${cat.color};">
                            ${cat.icon}
                        </div>
                        <div class="trans-info">
                            <span class="trans-title">${tx.note || cat.name}</span>
                            <span class="trans-meta">${cat.name} • ${dateFormatted}</span>
                        </div>
                    </div>
                    <div class="trans-amount-group">
                        <span class="trans-amount ${tx.type}">${tx.type === 'income' ? '+' : '-'} ${this.formatRupiah(tx.amount)}</span>
                        <div class="trans-actions">
                            <button class="btn-action-small edit" onclick="app.openTransactionModal('${tx.id}')" title="Edit">✏</button>
                            <button class="btn-action-small delete" onclick="app.triggerDeleteTransaction('${tx.id}')" title="Hapus">🗑</button>
                        </div>
                    </div>
                `;
                recentContainer.appendChild(item);
            });
        }

        this.renderDashboardChart();
    }

    formatDisplayDate(dateStr) {
        let cleanDate = dateStr;
        if (dateStr && dateStr.includes('T')) {
            cleanDate = dateStr.split('T')[0];
        }
        const d = new Date(cleanDate);
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    renderDashboardChart() {
        const ctx = document.getElementById('chart-dashboard-flow').getContext('2d');
        
        if (this.charts.dashboardFlow) {
            this.charts.dashboardFlow.destroy();
        }

        const monthsData = [];
        const incomes = [];
        const expenses = [];

        const now = new Date();
        for (let i = 5; i >= 0; i--) {
            const m = new Date(now.getFullYear(), now.getMonth() - i, 1);
            const label = m.toLocaleDateString('id-ID', { month: 'short' });
            monthsData.push(label);

            const monthTx = this.transactions.filter(t => {
                const tDate = new Date(t.date);
                return tDate.getMonth() === m.getMonth() && tDate.getFullYear() === m.getFullYear();
            });

            const sum = this.calculateSummary(monthTx);
            incomes.push(sum.totalIncome);
            expenses.push(sum.totalExpense);
        }

        this.charts.dashboardFlow = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: monthsData,
                datasets: [
                    {
                        label: 'Pemasukan',
                        data: incomes,
                        backgroundColor: '#10b981',
                        borderRadius: 6,
                    },
                    {
                        label: 'Pengeluaran',
                        data: expenses,
                        backgroundColor: '#f43f5e',
                        borderRadius: 6,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: { color: '#94a3b8', font: { family: 'Plus Jakarta Sans' } }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#94a3b8' }
                    },
                    y: {
                        grid: { color: 'rgba(255, 255, 255, 0.05)' },
                        ticks: {
                            color: '#94a3b8',
                            callback: (value) => {
                                if (value >= 1000000) return 'Rp ' + (value / 1000000) + 'jt';
                                if (value >= 1000) return 'Rp ' + (value / 1000) + 'rb';
                                return 'Rp ' + value;
                            }
                        }
                    }
                }
            }
        });
    }

    // 2. RENDERING: TRANSACTIONS LIST WITH FILTERS & PAGINATION
    setupFilterListeners() {
        const triggers = ['filter-search', 'filter-type', 'filter-category', 'filter-period'];
        triggers.forEach(id => {
            document.getElementById(id).addEventListener('change', () => {
                this.updateFiltersAndRender();
            });
            if (id === 'filter-search') {
                document.getElementById(id).addEventListener('input', () => {
                    this.updateFiltersAndRender();
                });
            }
        });

        document.getElementById('filter-period').addEventListener('change', (e) => {
            const container = document.getElementById('custom-date-container');
            if (e.target.value === 'custom') {
                container.style.display = 'flex';
                if (!document.getElementById('filter-start-date').value) {
                    const thirtyDaysAgo = new Date();
                    thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
                    document.getElementById('filter-start-date').value = formatDateISO(thirtyDaysAgo);
                    document.getElementById('filter-end-date').value = formatDateISO(new Date());
                }
            } else {
                container.style.display = 'none';
            }
        });

        document.getElementById('btn-apply-custom-date').addEventListener('click', (e) => {
            e.preventDefault();
            this.updateFiltersAndRender();
        });

        document.getElementById('btn-prev-page').addEventListener('click', () => {
            if (this.currentPage > 1) {
                this.currentPage--;
                this.renderTransactions();
            }
        });

        document.getElementById('btn-next-page').addEventListener('click', () => {
            const filtered = this.getFilteredTransactions();
            const maxPage = Math.ceil(filtered.length / this.itemsPerPage);
            if (this.currentPage < maxPage) {
                this.currentPage++;
                this.renderTransactions();
            }
        });
    }

    updateFiltersAndRender() {
        this.filters.search = document.getElementById('filter-search').value.toLowerCase().trim();
        this.filters.type = document.getElementById('filter-type').value;
        this.filters.category = document.getElementById('filter-category').value;
        this.filters.period = document.getElementById('filter-period').value;
        this.filters.startDate = document.getElementById('filter-start-date').value;
        this.filters.endDate = document.getElementById('filter-end-date').value;
        
        this.currentPage = 1;
        this.renderTransactions();
    }

    getFilteredTransactions() {
        let filtered = [...this.transactions];

        if (this.filters.search) {
            filtered = filtered.filter(t => {
                const noteMatch = t.note && t.note.toLowerCase().includes(this.filters.search);
                const category = this.categories.find(c => c.id === t.categoryId);
                const catMatch = category && category.name.toLowerCase().includes(this.filters.search);
                return noteMatch || catMatch;
            });
        }

        if (this.filters.type !== 'all') {
            filtered = filtered.filter(t => t.type === this.filters.type);
        }

        if (this.filters.category !== 'all') {
            filtered = filtered.filter(t => t.categoryId === this.filters.category);
        }

        if (this.filters.period !== 'all') {
            const today = new Date();
            const startOfToday = new Date(today.getFullYear(), today.getMonth(), today.getDate());
            const endOfToday = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 23, 59, 59);

            filtered = filtered.filter(t => {
                let cleanDate = t.date;
                if (t.date && t.date.includes('T')) {
                    cleanDate = t.date.split('T')[0];
                }
                const txDate = new Date(cleanDate);
                
                if (this.filters.period === 'today') {
                    return txDate >= startOfToday && txDate <= endOfToday;
                } else if (this.filters.period === 'this-month') {
                    return txDate.getMonth() === today.getMonth() && txDate.getFullYear() === today.getFullYear();
                } else if (this.filters.period === 'last-month') {
                    let lastMonth = today.getMonth() - 1;
                    let lastYear = today.getFullYear();
                    if (lastMonth < 0) {
                        lastMonth = 11;
                        lastYear -= 1;
                    }
                    return txDate.getMonth() === lastMonth && txDate.getFullYear() === lastYear;
                } else if (this.filters.period === 'custom') {
                    if (this.filters.startDate && this.filters.endDate) {
                        const start = new Date(this.filters.startDate);
                        const end = new Date(this.filters.endDate);
                        end.setHours(23, 59, 59);
                        return txDate >= start && txDate <= end;
                    }
                }
                return true;
            });
        }

        return filtered;
    }

    renderTransactions() {
        const tableBody = document.getElementById('transactions-table-body');
        tableBody.innerHTML = '';

        const filtered = this.getFilteredTransactions();

        const totalItems = filtered.length;
        const maxPage = Math.ceil(totalItems / this.itemsPerPage) || 1;
        
        if (this.currentPage > maxPage) this.currentPage = maxPage;
        
        const startIndex = (this.currentPage - 1) * this.itemsPerPage;
        const endIndex = Math.min(startIndex + this.itemsPerPage, totalItems);

        document.getElementById('pagination-info-text').textContent = 
            totalItems > 0 
                ? `Menampilkan ${startIndex + 1}-${endIndex} dari ${totalItems} transaksi`
                : 'Menampilkan 0-0 dari 0 transaksi';
        
        document.getElementById('btn-prev-page').disabled = this.currentPage === 1;
        document.getElementById('btn-next-page').disabled = this.currentPage === maxPage;

        if (totalItems === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="5">
                        <div class="empty-state">
                            <div class="empty-state-title">Tidak Menemukan Hasil</div>
                            <div class="empty-state-desc">Coba ubah filter pencarian Anda atau tambahkan transaksi baru.</div>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        const pageItems = filtered.slice(startIndex, endIndex);
        pageItems.forEach(tx => {
            const cat = this.categories.find(c => c.id === tx.categoryId) || { icon: '💰', name: 'Lainnya', color: '#64748b' };
            const tr = document.createElement('tr');
            
            tr.innerHTML = `
                <td style="color: var(--text-secondary); font-weight: 500;">
                    ${this.formatDisplayDate(tx.date)}
                </td>
                <td>
                    <span class="badge-category" style="background-color: ${cat.color}15; color: ${cat.color}; border: 1px solid ${cat.color}25;">
                        <span>${cat.icon}</span> ${cat.name}
                    </span>
                </td>
                <td>
                    <div style="font-weight: 600; color: var(--text-primary);">${tx.note || '-'}</div>
                </td>
                <td style="text-align: right; font-weight: 700;" class="${tx.type}">
                    ${tx.type === 'income' ? '+' : '-'} ${this.formatRupiah(tx.amount)}
                </td>
                <td style="text-align: right;">
                    <button class="btn-action-small edit" onclick="app.openTransactionModal('${tx.id}')" title="Edit">✏</button>
                    <button class="btn-action-small delete" onclick="app.triggerDeleteTransaction('${tx.id}')" title="Hapus">🗑</button>
                </td>
            `;
            tableBody.appendChild(tr);
        });
    }

    // 3. RENDERING: REPORTS
    renderReports() {
        const periodSelect = document.getElementById('report-period');
        const activePeriod = periodSelect.value;
        
        if (!periodSelect.hasAttribute('data-listener-set')) {
            periodSelect.addEventListener('change', () => this.renderReports());
            periodSelect.setAttribute('data-listener-set', 'true');
        }

        let filtered = [...this.transactions];
        const today = new Date();

        if (activePeriod === 'this-month') {
            filtered = filtered.filter(t => {
                let cleanDate = t.date;
                if (t.date && t.date.includes('T')) {
                    cleanDate = t.date.split('T')[0];
                }
                const d = new Date(cleanDate);
                return d.getMonth() === today.getMonth() && d.getFullYear() === today.getFullYear();
            });
            document.getElementById('report-trend-label').textContent = 'Bulan Ini';
        } else if (activePeriod === 'last-3-months') {
            const threeMonthsAgo = new Date(today.getFullYear(), today.getMonth() - 2, 1);
            filtered = filtered.filter(t => {
                let cleanDate = t.date;
                if (t.date && t.date.includes('T')) {
                    cleanDate = t.date.split('T')[0];
                }
                return new Date(cleanDate) >= threeMonthsAgo;
            });
            document.getElementById('report-trend-label').textContent = '3 Bulan Terakhir';
        } else if (activePeriod === 'this-year') {
            filtered = filtered.filter(t => {
                let cleanDate = t.date;
                if (t.date && t.date.includes('T')) {
                    cleanDate = t.date.split('T')[0];
                }
                return new Date(cleanDate).getFullYear() === today.getFullYear();
            });
            document.getElementById('report-trend-label').textContent = 'Tahun ' + today.getFullYear();
        } else {
            document.getElementById('report-trend-label').textContent = 'Semua Waktu';
        }

        const sum = this.calculateSummary(filtered);
        const incomes = filtered.filter(t => t.type === 'income');
        const expenses = filtered.filter(t => t.type === 'expense');

        const avgIncome = incomes.length > 0 ? Math.round(sum.totalIncome / incomes.length) : 0;
        const avgExpense = expenses.length > 0 ? Math.round(sum.totalExpense / expenses.length) : 0;

        const categoryMap = {};
        expenses.forEach(t => {
            categoryMap[t.categoryId] = (categoryMap[t.categoryId] || 0) + t.amount;
        });

        let topExpenseCategoryName = '-';
        let topExpenseVal = 0;
        
        Object.entries(categoryMap).forEach(([catId, amount]) => {
            if (amount > topExpenseVal) {
                topExpenseVal = amount;
                const cat = this.categories.find(c => c.id === catId);
                if (cat) {
                    topExpenseCategoryName = `${cat.icon} ${cat.name}`;
                }
            }
        });

        document.getElementById('stat-avg-income').textContent = this.formatRupiah(avgIncome);
        document.getElementById('stat-avg-expense').textContent = this.formatRupiah(avgExpense);
        document.getElementById('stat-top-expense-cat').textContent = topExpenseCategoryName === '-' ? '-' : `${topExpenseCategoryName} (${this.formatRupiah(topExpenseVal)})`;
        document.getElementById('stat-total-volume').textContent = `${filtered.length} Transaksi`;

        this.renderReportCharts(filtered);
    }

    renderReportCharts(filteredData) {
        // --- 1. Line Chart ---
        const ctxTrend = document.getElementById('chart-report-trend').getContext('2d');
        if (this.charts.reportTrend) this.charts.reportTrend.destroy();

        const sorted = [...filteredData].sort((a, b) => {
            let ad = a.date.includes('T') ? a.date.split('T')[0] : a.date;
            let bd = b.date.includes('T') ? b.date.split('T')[0] : b.date;
            return new Date(ad) - new Date(bd);
        });

        const dateMap = {};
        sorted.forEach(t => {
            let cleanDate = t.date.includes('T') ? t.date.split('T')[0] : t.date;
            if (!dateMap[cleanDate]) {
                dateMap[cleanDate] = { income: 0, expense: 0 };
            }
            dateMap[cleanDate][t.type] += t.amount;
        });

        const labels = Object.keys(dateMap).map(d => this.formatDisplayDate(d));
        const trendIncomes = Object.values(dateMap).map(v => v.income);
        const trendExpenses = Object.values(dateMap).map(v => v.expense);

        this.charts.reportTrend = new Chart(ctxTrend, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Pemasukan',
                        data: trendIncomes,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.05)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2
                    },
                    {
                        label: 'Pengeluaran',
                        data: trendExpenses,
                        borderColor: '#f43f5e',
                        backgroundColor: 'rgba(244, 63, 94, 0.05)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { labels: { color: '#94a3b8' } }
                },
                scales: {
                    x: { ticks: { color: '#94a3b8' }, grid: { display: false } },
                    y: {
                        ticks: {
                            color: '#94a3b8',
                            callback: (value) => 'Rp ' + (value >= 1000 ? (value / 1000) + 'k' : value)
                        },
                        grid: { color: 'rgba(255, 255, 255, 0.05)' }
                    }
                }
            }
        });

        // --- 2. Doughnut Chart ---
        const ctxCats = document.getElementById('chart-report-categories').getContext('2d');
        if (this.charts.reportCategories) this.charts.reportCategories.destroy();

        const catSums = {};
        filteredData.filter(t => t.type === 'expense').forEach(tx => {
            catSums[tx.categoryId] = (catSums[tx.categoryId] || 0) + tx.amount;
        });

        const catLabels = [];
        const catData = [];
        const catColors = [];

        Object.entries(catSums).forEach(([catId, sum]) => {
            const cat = this.categories.find(c => c.id === catId) || { name: 'Lainnya', color: '#64748b' };
            catLabels.push(cat.name);
            catData.push(sum);
            catColors.push(cat.color);
        });

        if (catData.length === 0) {
            this.charts.reportCategories = new Chart(ctxCats, {
                type: 'doughnut',
                data: {
                    labels: ['Tidak Ada Pengeluaran'],
                    datasets: [{
                        data: [1],
                        backgroundColor: ['rgba(255, 255, 255, 0.05)'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { labels: { color: '#64748b' } },
                        tooltip: { enabled: false }
                    }
                }
            });
        } else {
            this.charts.reportCategories = new Chart(ctxCats, {
                type: 'doughnut',
                data: {
                    labels: catLabels,
                    datasets: [{
                        data: catData,
                        backgroundColor: catColors,
                        borderWidth: 1,
                        borderColor: 'rgba(255, 255, 255, 0.1)'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: { color: '#94a3b8', boxWidth: 12, font: { size: 10 } }
                        },
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const val = context.raw;
                                    const total = context.dataset.data.reduce((a,b) => a+b, 0);
                                    const pct = ((val / total) * 100).toFixed(1);
                                    return `${context.label}: ${this.formatRupiah(val)} (${pct}%)`;
                                }
                            }
                        }
                    },
                    cutout: '65%'
                }
            });
        }
    }

    // 4. RENDERING: CATEGORIES MANAGEMENT
    renderCategories() {
        const container = document.getElementById('categories-list-container');
        container.innerHTML = '';

        this.categories.forEach(cat => {
            const count = this.transactions.filter(t => t.categoryId === cat.id).length;
            
            const card = document.createElement('div');
            card.className = 'glass-card category-card';
            card.innerHTML = `
                <div class="category-card-info">
                    <div class="category-circle-icon" style="background-color: ${cat.color}15; color: ${cat.color}; border: 1px solid ${cat.color}25;">
                        ${cat.icon}
                    </div>
                    <div>
                        <div class="category-name">${cat.name}</div>
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 2px;">${count} Transaksi</div>
                    </div>
                </div>
                <div>
                    <button class="btn-action-small delete" onclick="app.deleteCategory('${cat.id}')" title="Hapus Kategori">🗑</button>
                </div>
            `;
            container.appendChild(card);
        });
    }
}

const app = new FinanceApp();
window.app = app;

document.addEventListener('DOMContentLoaded', () => {
    app.init();
});
