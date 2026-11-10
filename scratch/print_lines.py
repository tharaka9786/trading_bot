import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('scratch/apply_full_fintech_redesign.py', 'r', encoding='utf-8') as f:
    lines = f.readlines()

print(''.join(lines[515:555]))

