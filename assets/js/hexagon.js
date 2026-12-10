/**
 * Engine Football Hexagon Possession Battle (31 Petak, Pola 4-5-4-5-4-5-4)
 * - 2 Pemain: BLUES vs REDS
 * - Klik 1 petak target -> tebak pemain -> klaim & sebar berantai (BFS flood-fill) ke sisi tetangga yang cocok
 * - Skor = jumlah petak heksagon masing-masing tim; Bar Possession mengikuti rasio petak
 */
const HexagonGame = (() => {
    const TURN_SECONDS = 45;
    const SVG_NS = 'http://www.w3.org/2000/svg';

    const state = {
        tiles: [],
        rules: { spread_mode: 'flood_fill', allow_steal: false },
        activeTeam: 'BLUES',
        timers: { BLUES: TURN_SECONDS, REDS: TURN_SECONDS },
        timerInterval: null,
        usedPlayerIds: new Set(),
        gameOver: false,
    };

    const el = {
        svg: document.getElementById('hexBoardSvg'),
        hudBlues: document.getElementById('hudBlues'),
        hudReds: document.getElementById('hudReds'),
        timerBlues: document.getElementById('timerBlues'),
        timerReds: document.getElementById('timerReds'),
        scoreBlues: document.getElementById('scoreBlues'),
        scoreReds: document.getElementById('scoreReds'),
        possBluesPct: document.getElementById('possBluesPct'),
        possRedsPct: document.getElementById('possRedsPct'),
        possBluesBar: document.getElementById('possBluesBar'),
        possRedsBar: document.getElementById('possRedsBar'),
        feedback: document.getElementById('hexFeedback'),
    };

    function setFeedback(message, tone = '') {
        el.feedback.textContent = message;
        el.feedback.className = 'game-feedback' + (tone ? ` ${tone}` : '');
    }

    function formatTime(sec) {
        const m = Math.floor(sec / 60);
        const s = sec % 60;
        return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
    }

    function stopTimer() {
        if (state.timerInterval) {
            clearInterval(state.timerInterval);
            state.timerInterval = null;
        }
    }

    function startTimer() {
        stopTimer();
        state.timerInterval = setInterval(() => {
            if (state.gameOver) {
                stopTimer();
                return;
            }
            const team = state.activeTeam;
            state.timers[team] = Math.max(0, state.timers[team] - 1);
            renderHud();

            if (state.timers[team] <= 0) {
                const winner = team === 'BLUES' ? 'REDS' : 'BLUES';
                finishGame(`Waktu ${team} habis! ${winner} memenangkan pertandingan.`);
            }
        }, 1000);
    }

    function switchTurn() {
        state.activeTeam = state.activeTeam === 'BLUES' ? 'REDS' : 'BLUES';
        renderHud();
    }

    function computeScores() {
        let blues = 0;
        let reds = 0;
        for (const t of state.tiles) {
            if (t.owner === 'BLUES') blues++;
            else if (t.owner === 'REDS') reds++;
        }
        return { blues, reds, claimed: blues + reds };
    }

    function renderHud() {
        const { blues, reds, claimed } = computeScores();
        el.scoreBlues.textContent = String(blues);
        el.scoreReds.textContent = String(reds);

        let bluePct = 50;
        let redPct = 50;
        if (claimed > 0) {
            bluePct = Math.round((blues / claimed) * 100);
            redPct = 100 - bluePct;
        }

        el.possBluesPct.textContent = `${bluePct}%`;
        el.possRedsPct.textContent = `${redPct}%`;
        el.possBluesBar.style.width = `${bluePct}%`;
        el.possRedsBar.style.width = `${redPct}%`;

        el.timerBlues.textContent = formatTime(state.timers.BLUES);
        el.timerReds.textContent = formatTime(state.timers.REDS);

        el.hudBlues.classList.toggle('active-turn', !state.gameOver && state.activeTeam === 'BLUES');
        el.hudReds.classList.toggle('active-turn', !state.gameOver && state.activeTeam === 'REDS');
    }

    function hexPoints(cx, cy, radius) {
        const pts = [];
        for (let i = 0; i < 6; i++) {
            const angleDeg = 60 * i - 30; // pointy-top hexagon
            const angleRad = (Math.PI / 180) * angleDeg;
            pts.push(`${(cx + radius * Math.cos(angleRad)).toFixed(2)},${(cy + radius * Math.sin(angleRad)).toFixed(2)}`);
        }
        return pts.join(' ');
    }

    function splitLabel(text, maxChars = 13) {
        const words = String(text || '').split(' ');
        const lines = [];
        let current = '';
        for (const w of words) {
            if ((current + ' ' + w).trim().length <= maxChars) {
                current = (current + ' ' + w).trim();
            } else {
                if (current) lines.push(current);
                current = w;
            }
            if (lines.length === 2) break;
        }
        if (current && lines.length < 2) lines.push(current);
        return lines;
    }

    function renderBoard() {
        el.svg.innerHTML = '';

        const radius = 56;
        const hexW = Math.sqrt(3) * radius; // ~97px
        const rowStep = 1.5 * radius;       // 84px
        const startX = 165;
        const startY = 82;

        state.tiles.forEach((tile) => {
            const isEvenRow = tile.row % 2 === 0;
            const cx = startX + (tile.col + (isEvenRow ? 0.5 : 0)) * (hexW + 6);
            const cy = startY + tile.row * (rowStep + 4);

            const g = document.createElementNS(SVG_NS, 'g');
            g.classList.add('hex-tile');
            g.dataset.index = String(tile.index);

            if (tile.owner) {
                g.classList.add(`owner-${tile.owner}`);
                if (!state.rules.allow_steal) {
                    g.classList.add('locked');
                }
            }

            const poly = document.createElementNS(SVG_NS, 'polygon');
            poly.setAttribute('points', hexPoints(cx, cy, radius));
            g.appendChild(poly);

            const iconText = document.createElementNS(SVG_NS, 'text');
            iconText.setAttribute('x', cx);
            iconText.setAttribute('y', cy - 15);
            iconText.classList.add('hex-icon');
            iconText.textContent = FootballAPI.iconForCriterion(tile.criterion);
            g.appendChild(iconText);

            const lines = splitLabel(tile.criterion.short_label || tile.criterion.label);
            lines.forEach((line, idx) => {
                const lbl = document.createElementNS(SVG_NS, 'text');
                lbl.setAttribute('x', cx);
                lbl.setAttribute('y', cy + 6 + idx * 13);
                lbl.classList.add('hex-label');
                lbl.textContent = line;
                g.appendChild(lbl);
            });

            if (tile.claimedByPlayer) {
                const pText = document.createElementNS(SVG_NS, 'text');
                pText.setAttribute('x', cx);
                pText.setAttribute('y', cy + 34);
                pText.classList.add('hex-owner-player');
                pText.textContent = tile.claimedByPlayer.slice(0, 14);
                g.appendChild(pText);
            }

            g.addEventListener('click', () => handleTileClick(tile.index));
            el.svg.appendChild(g);
        });
    }

    function handleTileClick(tileIndex) {
        if (state.gameOver) return;
        const tile = state.tiles[tileIndex];
        if (!tile) return;

        if (tile.owner === state.activeTeam) {
            setFeedback('Petak tersebut sudah milik tim Anda.', 'error');
            return;
        }
        if (tile.owner !== null && !state.rules.allow_steal) {
            setFeedback('Petak milik lawan terkunci. Pilih petak netral lainnya.', 'error');
            return;
        }

        window.AppController.openPlayerModal({
            title: `Giliran ${state.activeTeam} — Klaim Petak #${tileIndex + 1}`,
            criteriaText: `${FootballAPI.iconForCriterion(tile.criterion)} ${tile.criterion.label} (${tile.criterion.sublabel})`,
            usedPlayerIds: state.usedPlayerIds,
            onSelect: (player) => submitMove(tileIndex, player),
        });
    }

    async function submitMove(tileIndex, player) {
        try {
            const result = await FootballAPI.validateMove({
                game: 'hexagon',
                player_id: player.id,
                target_index: tileIndex,
                active_team: state.activeTeam,
                tiles: state.tiles,
            });

            if (!result.valid) {
                setFeedback(result.reason || 'Jawaban tidak cocok. Giliran berpindah!', 'error');
                switchTurn();
                return;
            }

            state.usedPlayerIds.add(Number(player.id));
            const team = state.activeTeam;
            const waves = result.spread_waves || [result.claimed_tiles || [tileIndex]];

            // Animasi klaim & sebaran berantai per gelombang BFS
            waves.forEach((waveTiles, waveIdx) => {
                setTimeout(() => {
                    waveTiles.forEach((idx) => {
                        state.tiles[idx].owner = team;
                        state.tiles[idx].claimedByPlayer = result.player.name;
                    });
                    renderBoard();
                    waveTiles.forEach((idx) => {
                        const node = el.svg.querySelector(`.hex-tile[data-index="${idx}"]`);
                        if (node) node.classList.add('spread-pulse');
                    });
                    renderHud();
                }, waveIdx * 220);
            });

            const totalClaimedThisTurn = result.claimed_count || 1;
            const spreadMsg = totalClaimedThisTurn > 1
                ? `BOMBASTIS! ${result.player.name} mengklaim ${totalClaimedThisTurn} petak sekaligus (menyebar ke ${totalClaimedThisTurn - 1} petak tetangga)!`
                : `TEPAT! ${result.player.name} mengklaim petak target untuk ${team}.`;
            setFeedback(spreadMsg, 'success');

            setTimeout(() => {
                const { blues, reds, claimed } = computeScores();
                if (claimed >= state.tiles.length) {
                    if (blues > reds) {
                        finishGame(`Papan penuh! BLUES menang ${blues} - ${reds}!`);
                    } else if (reds > blues) {
                        finishGame(`Papan penuh! REDS menang ${reds} - ${blues}!`);
                    } else {
                        finishGame(`Papan penuh! Pertandingan berakhir SERI ${blues} - ${reds}!`);
                    }
                } else {
                    switchTurn();
                }
            }, waves.length * 230);
        } catch (err) {
            setFeedback(err.message, 'error');
        }
    }

    function finishGame(message) {
        state.gameOver = true;
        stopTimer();
        renderHud();
        setFeedback(message, 'success');
    }

    async function newGame() {
        stopTimer();
        setFeedback('Menyiapkan papan Football Hexagon (31 petak)...');

        try {
            const res = await FootballAPI.generateBoard('hexagon');
            state.tiles = res.board.tiles;
            state.rules = res.board.rules || state.rules;
            state.activeTeam = 'BLUES';
            state.timers = { BLUES: TURN_SECONDS, REDS: TURN_SECONDS };
            state.usedPlayerIds = new Set();
            state.gameOver = false;

            renderBoard();
            renderHud();
            startTimer();
            setFeedback('Papan siap! BLUES jalan duluan — pilih 1 petak dan cari pemain jembatan agar wilayahmu menyebar!');
        } catch (err) {
            el.svg.innerHTML = '';
            setFeedback(err.message, 'error');
        }
    }

    function pause() {
        stopTimer();
    }

    function resume() {
        if (!state.gameOver && state.tiles.length === 31) {
            startTimer();
        }
    }

    return { newGame, pause, resume };
})();
