import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if "action'] === 'run_scan'" in l or 'run_scan' in l:
        print(f"Line {i+1}:")
        print(''.join(lines[i:i+30]))
        break

