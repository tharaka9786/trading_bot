import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

print("Lines 1835-1920:")
print(''.join(lines[1835:1920]))

