// Test filter matching logic in Node.js
const assert = require('assert');

const activeFilters = {
    symbol: 'ALL',
    status: 'ALL',
    outcome: 'ALL',
    ai: 'ALL'
};

const minAiScore = 60.0;

function itemMatchesFilters(el) {
    const sym = (el.getAttribute('data-symbol') || '').toUpperCase();
    const stat = (el.getAttribute('data-status') || '').toUpperCase();
    const out = (el.getAttribute('data-outcome') || '').toUpperCase();
    const aiStr = el.getAttribute('data-ai');
    const ai = (aiStr !== null && aiStr !== '') ? parseFloat(aiStr) : null;
    const pnlStr = el.getAttribute('data-pnl');
    const pnl = (pnlStr !== null && pnlStr !== '') ? parseFloat(pnlStr) : null;

    // 1. Symbol Filter
    if (activeFilters.symbol && activeFilters.symbol !== 'ALL') {
        if (sym !== activeFilters.symbol) return false;
    }

    // 2. Status Filter
    if (activeFilters.status && activeFilters.status !== 'ALL') {
        if (activeFilters.status === 'PENDING' && stat !== 'PENDING') return false;
        if (activeFilters.status === 'TRIGGERED' && stat !== 'TRIGGERED') return false;
        if (activeFilters.status === 'INVALIDATED' && stat !== 'INVALIDATED') return false;
    }

    // 3. Outcome Filter
    if (activeFilters.outcome && activeFilters.outcome !== 'ALL') {
        if (activeFilters.outcome === 'WINNERS') {
            const isWinner = out === 'TP1_HIT' || out === 'TP2_HIT' || (pnl !== null && pnl > 0);
            if (!isWinner) return false;
        } else if (activeFilters.outcome === 'ACTIVE') {
            const isActive = out === 'ACTIVE' || out === 'IN_TRADE' || (stat === 'TRIGGERED' && out !== 'TP1_HIT' && out !== 'TP2_HIT' && out !== 'SL_HIT');
            if (!isActive) return false;
        } else if (activeFilters.outcome === 'LOSERS') {
            const isLoser = out === 'SL_HIT' || (pnl !== null && pnl < 0);
            if (!isLoser) return false;
        }
    }

    // 4. AI Score Filter
    if (activeFilters.ai && activeFilters.ai !== 'ALL') {
        if (activeFilters.ai === 'HIGH') {
            if (ai === null || isNaN(ai) || ai < 75.0) return false;
        } else if (activeFilters.ai === 'QUALIFIED') {
            if (ai === null || isNaN(ai) || ai < minAiScore) return false;
        } else if (activeFilters.ai === 'LOW') {
            if (ai !== null && !isNaN(ai) && ai >= minAiScore) return false;
        }
    }

    return true;
}

function mockElement(attrs) {
    return {
        getAttribute: (k) => attrs[k] !== undefined ? attrs[k] : null
    };
}

// Test items
const item1 = mockElement({ 'data-symbol': 'BTCUSDT', 'data-status': 'TRIGGERED', 'data-outcome': 'TP1_HIT', 'data-ai': '82.5', 'data-pnl': '2.0' });
const item2 = mockElement({ 'data-symbol': 'ETHUSDT', 'data-status': 'PENDING', 'data-outcome': 'NONE', 'data-ai': '65.0', 'data-pnl': '0' });
const item3 = mockElement({ 'data-symbol': 'SOLUSDT', 'data-status': 'TRIGGERED', 'data-outcome': 'SL_HIT', 'data-ai': '55.0', 'data-pnl': '-1.0' });
const item4 = mockElement({ 'data-symbol': 'TURBOUSDT', 'data-status': 'TRIGGERED', 'data-outcome': 'ACTIVE', 'data-ai': '76.0', 'data-pnl': '0' });

// 1. ALL ALL ALL ALL
console.log('Test 1: Default ALL');
assert.strictEqual(itemMatchesFilters(item1), true);
assert.strictEqual(itemMatchesFilters(item2), true);
assert.strictEqual(itemMatchesFilters(item3), true);
assert.strictEqual(itemMatchesFilters(item4), true);

// 2. Filter Symbol: BTCUSDT
console.log('Test 2: Pair BTCUSDT');
activeFilters.symbol = 'BTCUSDT';
assert.strictEqual(itemMatchesFilters(item1), true);
assert.strictEqual(itemMatchesFilters(item2), false);
assert.strictEqual(itemMatchesFilters(item3), false);
activeFilters.symbol = 'ALL';

// 3. Filter Status: PENDING
console.log('Test 3: Status PENDING');
activeFilters.status = 'PENDING';
assert.strictEqual(itemMatchesFilters(item1), false);
assert.strictEqual(itemMatchesFilters(item2), true);
assert.strictEqual(itemMatchesFilters(item3), false);
activeFilters.status = 'ALL';

// 4. Filter Outcome: WINNERS
console.log('Test 4: Outcome WINNERS');
activeFilters.outcome = 'WINNERS';
assert.strictEqual(itemMatchesFilters(item1), true);
assert.strictEqual(itemMatchesFilters(item2), false);
assert.strictEqual(itemMatchesFilters(item3), false);
assert.strictEqual(itemMatchesFilters(item4), false);
activeFilters.outcome = 'ALL';

// 5. Filter Outcome: ACTIVE
console.log('Test 5: Outcome ACTIVE');
activeFilters.outcome = 'ACTIVE';
assert.strictEqual(itemMatchesFilters(item1), false);
assert.strictEqual(itemMatchesFilters(item2), false);
assert.strictEqual(itemMatchesFilters(item3), false);
assert.strictEqual(itemMatchesFilters(item4), true);
activeFilters.outcome = 'ALL';

// 6. Filter Outcome: LOSERS
console.log('Test 6: Outcome LOSERS');
activeFilters.outcome = 'LOSERS';
assert.strictEqual(itemMatchesFilters(item1), false);
assert.strictEqual(itemMatchesFilters(item2), false);
assert.strictEqual(itemMatchesFilters(item3), true);
assert.strictEqual(itemMatchesFilters(item4), false);
activeFilters.outcome = 'ALL';

// 7. Filter AI: HIGH (>= 75)
console.log('Test 7: AI HIGH');
activeFilters.ai = 'HIGH';
assert.strictEqual(itemMatchesFilters(item1), true);
assert.strictEqual(itemMatchesFilters(item2), false);
assert.strictEqual(itemMatchesFilters(item3), false);
assert.strictEqual(itemMatchesFilters(item4), true);
activeFilters.ai = 'ALL';

// 8. Filter AI: LOW (< 60)
console.log('Test 8: AI LOW');
activeFilters.ai = 'LOW';
assert.strictEqual(itemMatchesFilters(item1), false);
assert.strictEqual(itemMatchesFilters(item2), false);
assert.strictEqual(itemMatchesFilters(item3), true);
assert.strictEqual(itemMatchesFilters(item4), false);
activeFilters.ai = 'ALL';

console.log('ALL FILTER LOGIC UNIT TESTS PASSED!');

