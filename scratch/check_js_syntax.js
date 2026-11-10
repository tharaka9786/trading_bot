const fs = require('fs');
const vm = require('vm');

let code = fs.readFileSync(__dirname + '/extracted_chart.js', 'utf8');
code = code.replace(/<script[^>]*>/, '').replace(/<\/script>/, '');

try {
    new vm.Script(code);
    console.log('EXTRACTED RENDERED JS: SYNTAX 100% VALID!');
} catch (e) {
    console.error('JS SYNTAX ERROR:', e);
    process.exit(1);
}

