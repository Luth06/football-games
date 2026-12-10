<?php
declare(strict_types=1);
require_once __DIR__ . '/config/env.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Football Arena — Hexagon Possession Battle &amp; Tic Tac Toe</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="brand">
            <span class="brand-badge">⚽</span>
            <div>
                <h1>Football Trivia Arena</h1>
                <p class="subtitle">Hexagon Possession Battle &amp; 3×3 Tic Tac Toe</p>
            </div>
        </div>

        <nav class="mode-tabs" role="tablist">
            <button id="tabHexagon" class="tab-btn active" data-mode="hexagon" role="tab" aria-selected="true">
                Hexagon Battle (31)
            </button>
            <button id="tabTicTacToe" class="tab-btn" data-mode="tictactoe" role="tab" aria-selected="false">
                Tic Tac Toe (3×3)
            </button>
        </nav>

        <div class="topbar-actions">
            <span id="dbStatusBadge" class="status-pill">Memeriksa DB...</span>
            <button id="btnNewGame" class="btn-primary">Papan Baru</button>
        </div>
    </header>

    <main class="arena-container">
        <!-- =============================================================== -->
        <!-- SECTION 1: FOOTBALL HEXAGON POSSESSION BATTLE (31 PETAK)        -->
        <!-- =============================================================== -->
        <section id="hexagonSection" class="game-section active">
            <div class="hex-hud">
                <div class="team-panel team-blues active-turn" id="hudBlues">
                    <div class="team-header">
                        <span class="turn-dot" id="dotBlues"></span>
                        <span class="team-name">BLUES</span>
                    </div>
                    <div class="team-timer" id="timerBlues">00:45</div>
                </div>

                <div class="scoreboard-center">
                    <div class="score-display">
                        <span id="scoreBlues" class="score-num blue-text">0</span>
                        <span class="score-sep">-</span>
                        <span id="scoreReds" class="score-num red-text">0</span>
                    </div>
                    <div class="possession-wrapper">
                        <div class="possession-labels">
                            <span id="possBluesPct">50%</span>
                            <span class="poss-title">POSSESSION</span>
                            <span id="possRedsPct">50%</span>
                        </div>
                        <div class="possession-bar">
                            <div id="possBluesBar" class="poss-fill-blue" style="width: 50%"></div>
                            <div id="possRedsBar" class="poss-fill-red" style="width: 50%"></div>
                        </div>
                    </div>
                </div>

                <div class="team-panel team-reds" id="hudReds">
                    <div class="team-header">
                        <span class="team-name">REDS</span>
                        <span class="turn-dot" id="dotReds"></span>
                    </div>
                    <div class="team-timer" id="timerReds">00:45</div>
                </div>
            </div>

            <div class="hex-board-wrapper">
                <svg id="hexBoardSvg" viewBox="0 0 820 680" aria-label="Papan Football Hexagon 31 Petak"></svg>
            </div>

            <div class="game-feedback" id="hexFeedback">
                Pilih salah satu petak heksagon lalu tebak nama pemain bola yang cocok. Klaim akan menyebar otomatis ke petak tetangga yang juga cocok!
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- SECTION 2: FOOTBALL TIC TAC TOE (GRID 3x3)                      -->
        <!-- =============================================================== -->
        <section id="tictactoeSection" class="game-section">
            <div class="ttt-toolbar">
                <div class="ttt-mode-switch">
                    <label>
                        <input type="radio" name="tttMode" value="pvp" checked> 2 Player (X vs O)
                    </label>
                    <label>
                        <input type="radio" name="tttMode" value="solo"> Solo Mode (9 Kotak, 3 Nyawa)
                    </label>
                </div>
                <div class="ttt-status">
                    Giliran: <strong id="tttTurnLabel" class="blue-text">Player X</strong>
                    <span class="sep">|</span>
                    Waktu: <strong id="tttTimer">30s</strong>
                    <span id="tttLivesWrap" class="hidden">
                        <span class="sep">|</span>
                        Nyawa: <strong id="tttLives">❤️❤️❤️</strong>
                    </span>
                </div>
            </div>

            <div id="tttGrid" class="ttt-grid" aria-label="Papan Football Tic Tac Toe 3x3"></div>

            <div class="game-feedback" id="tttFeedback">
                Klik kotak irisan untuk menebak pemain bola yang memenuhi kriteria baris dan kolom sekaligus.
            </div>
        </section>
    </main>

    <!-- =================================================================== -->
    <!-- MODAL PENCARIAN PEMAIN (LIVE AUTOCOMPLETE)                          -->
    <!-- =================================================================== -->
    <div id="playerModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-backdrop" id="modalBackdrop"></div>
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h2 id="modalTitle">Tebak Pemain Bola</h2>
                    <p id="modalCriteriaText" class="modal-criteria"></p>
                </div>
                <button id="modalCloseBtn" class="modal-close" aria-label="Tutup">&times;</button>
            </div>

            <div class="search-box">
                <input
                    type="text"
                    id="playerSearchInput"
                    placeholder="Ketik nama pemain (misal: Messi, Ronaldo, Kaka, Modric)..."
                    autocomplete="off"
                >
                <div id="searchSpinner" class="spinner hidden">Mencari...</div>
            </div>

            <ul id="autocompleteList" class="autocomplete-list"></ul>
            <p class="modal-hint">Satu pemain hanya bisa digunakan 1 kali dalam pertandingan yang sama.</p>
        </div>
    </div>

    <script src="assets/js/api.js"></script>
    <script src="assets/js/hexagon.js"></script>
    <script src="assets/js/tictactoe.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
