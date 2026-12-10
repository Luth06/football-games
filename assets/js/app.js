/**
 * Controller global: tab mode game, status database, dan modal live autocomplete (debounce 250ms).
 */
window.AppController = (() => {
    let activeMode = 'hexagon';
    let modalContext = null;
    let debounceTimer = null;

    const el = {
        tabHex: document.getElementById('tabHexagon'),
        tabTtt: document.getElementById('tabTicTacToe'),
        secHex: document.getElementById('hexagonSection'),
        secTtt: document.getElementById('tictactoeSection'),
        btnNewGame: document.getElementById('btnNewGame'),
        dbBadge: document.getElementById('dbStatusBadge'),

        modal: document.getElementById('playerModal'),
        modalBackdrop: document.getElementById('modalBackdrop'),
        modalCloseBtn: document.getElementById('modalCloseBtn'),
        modalTitle: document.getElementById('modalTitle'),
        modalCriteriaText: document.getElementById('modalCriteriaText'),
        searchInput: document.getElementById('playerSearchInput'),
        searchSpinner: document.getElementById('searchSpinner'),
        acList: document.getElementById('autocompleteList'),
    };

    function switchMode(mode) {
        activeMode = mode;
        const isHex = mode === 'hexagon';

        el.tabHex.classList.toggle('active', isHex);
        el.tabTtt.classList.toggle('active', !isHex);
        el.secHex.classList.toggle('active', isHex);
        el.secTtt.classList.toggle('active', !isHex);

        if (isHex) {
            TicTacToeGame.pause();
            HexagonGame.resume();
        } else {
            HexagonGame.pause();
            if (!document.querySelector('#tttGrid .ttt-cell')) {
                TicTacToeGame.newGame();
            } else {
                TicTacToeGame.resume();
            }
        }
    }

    function openPlayerModal({ title, criteriaText, usedPlayerIds, onSelect }) {
        modalContext = { usedPlayerIds, onSelect };
        el.modalTitle.textContent = title;
        el.modalCriteriaText.textContent = criteriaText;
        el.searchInput.value = '';
        el.acList.innerHTML = '';
        el.modal.classList.remove('hidden');
        setTimeout(() => el.searchInput.focus(), 30);
    }

    function closePlayerModal() {
        el.modal.classList.add('hidden');
        modalContext = null;
    }

    function renderAutocomplete(players) {
        el.acList.innerHTML = '';
        if (!players.length) {
            const li = document.createElement('li');
            li.className = 'autocomplete-item disabled';
            li.textContent = 'Pemain tidak ditemukan.';
            el.acList.appendChild(li);
            return;
        }

        const used = modalContext?.usedPlayerIds || new Set();

        players.forEach((p) => {
            const isUsed = used.has(Number(p.id));
            const li = document.createElement('li');
            li.className = 'autocomplete-item' + (isUsed ? ' disabled' : '');

            const left = document.createElement('div');
            const nameEl = document.createElement('div');
            nameEl.className = 'ac-name';
            nameEl.textContent = p.name;

            const metaEl = document.createElement('div');
            metaEl.className = 'ac-meta';
            const parts = [];
            if (p.nationality) parts.push(p.nationality);
            if (p.birth_year) parts.push(`Lahir ${p.birth_year}`);
            if (p.position) parts.push(p.position);
            metaEl.textContent = parts.join(' • ') || 'Pemain Bola';

            left.append(nameEl, metaEl);

            const right = document.createElement('span');
            right.className = 'ac-meta';
            right.textContent = isUsed ? 'Sudah dipakai' : 'Pilih →';

            li.append(left, right);

            if (!isUsed) {
                li.addEventListener('click', () => {
                    const cb = modalContext?.onSelect;
                    closePlayerModal();
                    if (typeof cb === 'function') cb(p);
                });
            }

            el.acList.appendChild(li);
        });
    }

    el.searchInput.addEventListener('input', () => {
        const q = el.searchInput.value.trim();
        clearTimeout(debounceTimer);

        if (q.length < 2) {
            el.acList.innerHTML = '';
            return;
        }

        debounceTimer = setTimeout(async () => {
            el.searchSpinner.classList.remove('hidden');
            try {
                const res = await FootballAPI.searchPlayers(q, 12);
                renderAutocomplete(res.players || []);
            } catch (err) {
                el.acList.innerHTML = `<li class="autocomplete-item disabled">${err.message}</li>`;
            } finally {
                el.searchSpinner.classList.add('hidden');
            }
        }, 250);
    });

    el.tabHex.addEventListener('click', () => switchMode('hexagon'));
    el.tabTtt.addEventListener('click', () => switchMode('tictactoe'));
    el.btnNewGame.addEventListener('click', () => {
        if (activeMode === 'hexagon') HexagonGame.newGame();
        else TicTacToeGame.newGame();
    });

    el.modalBackdrop.addEventListener('click', closePlayerModal);
    el.modalCloseBtn.addEventListener('click', closePlayerModal);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !el.modal.classList.contains('hidden')) {
            closePlayerModal();
        }
    });

    async function init() {
        try {
            const stats = await FootballAPI.getStats();
            if (stats.ready) {
                el.dbBadge.textContent = `${stats.counts.players.toLocaleString('id-ID')} Pemain • Siap`;
                el.dbBadge.classList.add('ready');
            } else {
                el.dbBadge.textContent = 'DB Kosong (Jalankan import_all.php)';
                el.dbBadge.classList.add('warn');
            }
        } catch (err) {
            el.dbBadge.textContent = 'DB Belum Terkoneksi';
            el.dbBadge.classList.add('warn');
        }

        HexagonGame.newGame();
    }

    init();

    return { openPlayerModal, closePlayerModal };
})();
