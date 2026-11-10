import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

import re
m = re.search(r'<header class="header">.*?</header>', text, re.DOTALL)
if m:
    print(m.group(0))

