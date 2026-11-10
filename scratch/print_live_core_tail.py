import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('assets/js/live_core.js', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

print(''.join(lines[160:]))

