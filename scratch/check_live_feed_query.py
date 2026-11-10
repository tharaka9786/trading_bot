import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('api/live_feed.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

import re
m = re.search(r'SELECT.*?FROM `smc_signals`', text, re.DOTALL)
if m:
    print(m.group(0))
else:
    print("Direct query not matched, looking for latest_signals:")
    for line in text.splitlines():
        if 'latest_signals' in line or 'smc_signals' in line:
            print('  ', line)

