import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if 'function renderCompactTableRowHtml' in l:
        print(f"renderCompactTableRowHtml found at line {i+1}:")
        print(''.join(lines[i:i+80]))
        break

