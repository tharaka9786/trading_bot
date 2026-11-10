with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines[1837:2471]):
    line_num = 1838 + i
    trimmed = l.strip()
    if any(k in trimmed for k in ['<!--', '<div class="header">', '<header', '<div class="perf-panel">', '<div class="ai-panel">', '<div class="ticker-strip">', '<div class="htf-matrix-widget">', '<div class="metric-strip">', 'class="metric-grid"', '<details class="log-accordion">', '<div class="card">', 'id="signalsCardsGrid"', 'id="signalsTableContainer"', 'id="see-more-container"']):
        print(f"Line {line_num}: {trimmed[:80]}")

