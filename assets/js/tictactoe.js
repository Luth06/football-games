/**
 * Engine Football Tic Tac Toe (Grid 3x3)
 * - Mendukung mode 2 Player (X vs O) dan Solo Mode (isi 9 kotak dengan 3 nyawa)
 * - Validasi irisan 2 kriteria dilakukan di server (api/validate_move.php)
 */
const TicTacToeGame = (() => {
    const TURN_SECONDS = 30;
    const WIN_LINES = [
        [0, 1, 2], [3, 4, 5], [6, 7, 8],
        [0, 3, 6], [1, 4, 7], [2, 5, 8],
        [0, 4, 8], [2, 4, 6],
    ];

    const state = {
        mode: 'pvp', // 'pvp' | 'solo'
        rows: [],
        cols: [],
        cells: Array(9).fill(null),
        turn: 'X',
        lives: 3,
        timeLeft: TURN_SECONDS,
        timerInterval: null,
        usedPlayerIds: new Set(),
        gameOver: false,
    };

    const el = {
        grid: document.getElementById('tttGrid'),
        turnLabel: document.getElementById('tttTurnLabel'),
        timer: document.getElementById('tttTimer'),
        livesWrap: document.getElementById('tttLivesWrap'),
        lives: document.getElementById('tttLives'),
        feedback: document.getElementById('tttFeedback'),
    };

    document.querySelectorAll('input[name="tttMode"]').forEach((radio) => {
        radio.addEventListener('change', (e) => {
            state.mode = e.target.value;
            newGame();
        });
    });

    function setFeedback(msg, tone = '') {
        el.feedback.textContent = msg;
        el.feedback.className = 'game-feedback' + (tone ? ` ${tone}` : '');
    }

    function stopTimer() {
        if (state.timerInterval) {
            clearInterval(state.timerInterval);
            state.timerInterval = null;
        }
    }

    function startTimer() {
        stopTimer();
        state.timeLeft = TURN_SECONDS;
        renderStatus();

        state.timerInterval = setInterval(() => {
            if (state.gameOver) {
                stopTimer();
                return;
            }
            state.timeLeft--;
            renderStatus();
            if (state.timeLeft <= 0) {
                if (state.mode === 'pvp') {
                    setFeedback(`Waktu Player ${state.turn} habis! Giliran pindah.`, 'error');
                    state.turn = state.turn === 'X' ? 'O' : 'X';
                    state.timeLeft = TURN_SECONDS;
                    renderStatus();
                } else {
                    loseLife('Waktu habis! Kehilangan 1 nyawa.');
                }
            }
        }, 1000);
    }

    function renderStatus() {
        el.timer.textContent = `${state.timeLeft}s`;
        if (state.mode === 'solo') {
            el.turnLabel.textContent = 'Solo';
            el.turnLabel.className = 'blue-text';
            el.livesWrap.classList.remove('hidden');
            el.lives.textContent = '❤️'.repeat(Math.max(0, state.lives)) || '💀';
        } else {
            el.turnLabel.textContent = `Player ${state.turn}`;
            el.turnLabel.className = state.turn === 'X' ? 'blue-text' : 'red-text';
            el.livesWrap.classList.add('hidden');
        }
    }

    function makeHeaderCell(crit) {
        const div = document.createElement('div');
        div.className = 'ttt-header';
        div.innerHTML = `
            <span class="crit-badge">${FootballAPI.iconForCriterion(crit)}</span>
            <span class="crit-title"></span>
            <span class="crit-sub"></span>
        `;
        div.querySelector('.crit-title').textContent = crit.label;
        div.querySelector('.crit-sub').textContent = crit.sublabel || '';
        return div;
    }

    function renderGrid() {
        el.grid.innerHTML = '';

        const corner = document.createElement('div');
        corner.className = 'ttt-corner';
        corner.textContent = '⚽';
        el.grid.appendChild(corner);

        state.cols.forEach((colCrit) => el.grid.appendChild(makeHeaderCell(colCrit)));

        for (let r = 0; r < 3; r++) {
            el.grid.appendChild(makeHeaderCell(state.rows[r]));
            for (let c = 0; c < 3; c++) {
                const idx = r * 3 + c;
                const cellData = state.cells[idx];
                const cell = document.createElement('div');
                cell.className = 'ttt-cell';

                if (cellData) {
                    cell.classList.add('claimed', `mark-${cellData.mark}`);
                    const markEl = document.createElement('div');
                    markEl.className = 'ttt-mark';
                    markEl.textContent = cellData.mark;

                    const nameEl = document.createElement('div');
                    nameEl.className = 'ttt-player-name';
                    nameEl.textContent = cellData.playerName;

                    const rarityEl = document.createElement('div');
                    rarityEl.className = 'ttt-rarity';
                    rarityEl.textContent = `Rarity ${cellData.rarity}%`;

                    cell.append(markEl, nameEl, rarityEl);
                } else {
                    const hint = document.createElement('span');
                    hint.style.color = '#64748b';
                    hint.style.fontSize = '0.82rem';
                    hint.textContent = 'Klik untuk tebak';
                    cell.appendChild(hint);
                    cell.addEventListener('click', () => handleCellClick(r, c));
                }

                el.grid.appendChild(cell);
            }
        }
    }

    function handleCellClick(r, c) {
        if (state.gameOver) return;
        const idx = r * 3 + c;
        if (state.cells[idx]) return;

        const rowCrit = state.rows[r];
        const colCrit = state.cols[c];

        window.AppController.openPlayerModal({
            title: state.mode === 'solo' ? 'Solo Mode — Tebak Pemain' : `Giliran Player ${state.turn}`,
            criteriaText: `${rowCrit.label}  ×  ${colCrit.label}`,
            usedPlayerIds: state.usedPlayerIds,
            onSelect: (player) => submitMove(r, c, player),
        });
    }

    function loseLife(msg) {
        state.lives--;
        renderStatus();
        if (state.lives <= 0) {
            state.gameOver = true;
            stopTimer();
            setFeedback('Nyawa habis! Permainan Solo berakhir.', 'error');
        } else {
            state.timeLeft = TURN_SECONDS;
            setFeedback(msg, 'error');
        }
    }

    function checkWinner() {
        for (const [a, b, c] of WIN_LINES) {
            if (state.cells[a] && state.cells[b] && state.cells[c]) {
                if (state.cells[a].mark === state.cells[b].mark && state.cells[b].mark === state.cells[c].mark) {
                    return state.cells[a].mark;
                }
            }
        }
        return null;
    }

    async function submitMove(r, c, player) {
        const idx = r * 3 + c;
        try {
            const res = await FootballAPI.validateMove({
                game: 'tictactoe',
                player_id: player.id,
                row_criterion: state.rows[r],
                col_criterion: state.cols[c],
            });

            if (!res.valid) {
                if (state.mode === 'solo') {
                    loseLife(res.reason || 'Jawaban salah! Kehilangan 1 nyawa.');
                } else {
                    setFeedback(`${res.reason} Giliran pindah!`, 'error');
                    state.turn = state.turn === 'X' ? 'O' : 'X';
                    state.timeLeft = TURN_SECONDS;
                    renderStatus();
                }
                return;
            }

            state.usedPlayerIds.add(Number(player.id));
            state.cells[idx] = {
                mark: state.mode === 'solo' ? 'X' : state.turn,
                playerName: res.player.name,
                rarity: res.rarity_score || 50,
            };

            renderGrid();

            if (state.mode === 'pvp') {
                const winner = checkWinner();
                if (winner) {
                    state.gameOver = true;
                    stopTimer();
                    setFeedback(`Player ${winner} MENANG dengan ${res.player.name}!`, 'success');
                    return;
                }
                if (state.cells.every(Boolean)) {
                    state.gameOver = true;
                    stopTimer();
                    setFeedback('Papan penuh! Pertandingan berakhir SERI.', 'success');
                    return;
                }
                setFeedback(`Benar! ${res.player.name} cocok (Rarity ${res.rarity_score}%).`, 'success');
                state.turn = state.turn === 'X' ? 'O' : 'X';
                state.timeLeft = TURN_SECONDS;
                renderStatus();
            } else {
                if (state.cells.every(Boolean)) {
                    state.gameOver = true;
                    stopTimer();
                    setFeedback('SEMPURNA! Semua 9 kotak berhasil diselesaikan!', 'success');
                    return;
                }
                setFeedback(`Benar! ${res.player.name} cocok (Rarity ${res.rarity_score}%).`, 'success');
                state.timeLeft = TURN_SECONDS;
                renderStatus();
            }
        } catch (err) {
            setFeedback(err.message, 'error');
        }
    }

    async function newGame() {
        stopTimer();
        setFeedback('Membuat papan Tic Tac Toe 3×3 yang dijamin solvable...');

        try {
            const res = await FootballAPI.generateBoard('tictactoe');
            state.rows = res.board.rows;
            state.cols = res.board.cols;
            state.cells = Array(9).fill(null);
            state.turn = 'X';
            state.lives = 3;
            state.usedPlayerIds = new Set();
            state.gameOver = false;

            renderGrid();
            startTimer();
            setFeedback('Papan siap! Pilih kotak dan tebak pemain yang memenuhi kriteria baris & kolom.');
        } catch (err) {
            el.grid.innerHTML = '';
            setFeedback(err.message, 'error');
        }
    }

    function pause() {
        stopTimer();
    }

    function resume() {
        if (!state.gameOver && state.rows.length === 3) {
            startTimer();
        }
    }

    return { newGame, pause, resume };
})();
