import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('cron/scan_cron.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if 'OutcomeEvaluator' in l or 'evaluateActiveTrades' in l:
        print(f"Line {i+1}:")
        print(''.join(lines[max(0, i-5):min(len(lines), i+20)]))

