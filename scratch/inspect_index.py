with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()
print(f'Total lines: {len(lines)}')

markers = [
    '<style', '</style', 'class="header"', 'stat-win-rate',
    'signalsCardsGrid', 'signalsTable', '<script', 'id="pairFilterSelect"',
    'id="btn-view-cards"', 'id="heartbeatDot"'
]

for i, line in enumerate(lines):
    for m in markers:
        if m in line:
            print(f'{i+1}: {line.strip()[:100]}')
            break

