import re
import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

m = re.search(r'<div class="header-actions">.*?</div>', text, re.DOTALL)
if m:
    print(m.group(0))
