import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('engine/outcome_evaluator.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

print(''.join(lines[35:60]))

