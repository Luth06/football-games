/**
 * Helper API terpusat untuk berkomunikasi dengan backend PHP (JSON REST API).
 */
const FootballAPI = (() => {
    async function requestJson(url, options = {}) {
        const res = await fetch(url, options);
        let data;
        try {
            data = await res.json();
        } catch (err) {
            throw new Error(`Respons server bukan JSON (HTTP ${res.status}).`);
        }
        if (!res.ok || data.ok === false) {
            throw new Error(data.error || `Terjadi kesalahan server (HTTP ${res.status}).`);
        }
        return data;
    }

    function getStats() {
        return requestJson('api/stats.php');
    }

    function generateBoard(game) {
        return requestJson(`api/generate_board.php?game=${encodeURIComponent(game)}`);
    }

    function searchPlayers(query, limit = 10) {
        return requestJson(
            `api/search_player.php?q=${encodeURIComponent(query)}&limit=${encodeURIComponent(limit)}`
        );
    }

    function validateMove(payload) {
        return requestJson('api/validate_move.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    }

    function iconForCriterion(crit) {
        switch (crit?.icon_type) {
            case 'jersey':  return '👕';
            case 'flag':    return '🏳️';
            case 'manager': return '👔';
            case 'league':  return '🏟️';
            case 'trophy':  return '🏆';
            default:        return '⚽';
        }
    }

    return {
        getStats,
        generateBoard,
        searchPlayers,
        validateMove,
        iconForCriterion,
    };
})();
