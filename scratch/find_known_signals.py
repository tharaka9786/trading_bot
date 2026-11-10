import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if 'const knownSignalIds' in l:
        print(f"Line {i+1}:")
        print(''.join(lines[i:i+25]))
    if 'if (!knownSignalIds.has(sid))' in l:
        print(f"Line {i+1}:")
        print(''.join(lines[i-10:i+35]))

