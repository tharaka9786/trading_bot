const fs = require('fs');
const vm = require('vm');

const html = fs.readFileSync(__dirname + '/../chart.php', 'utf8');
const scriptMatches = [...html.matchAll(/<script type="text\/javascript">([\s\S]*?)<\/script>/gi)];

console.log(`Found ${scriptMatches.length} script blocks.`);

scriptMatches.forEach((m, idx) => {
    const code = m[1];
    try {
        new vm.Script(code);
        console.log(`Script block ${idx + 1}: SYNTAX VALID`);
    } catch (e) {
        console.error(`Script block ${idx + 1} ERROR:`, e.message);
        process.exit(1);
    }
});

