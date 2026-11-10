import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('engine/outcome_evaluator.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if 'function evaluateSingleTrade' in l:
        print(f"Line {i+1}:")
        print(''.join(lines[i:i+90]))
        break

