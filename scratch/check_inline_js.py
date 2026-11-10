import re
import subprocess

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

# Replace PHP tags <?php ... ?> with safe mock literals
clean_js = re.sub(r'<\?php.*?\?>', '2026-11-04', text)
scripts = re.findall(r'<script>(.*?)</script>', clean_js, re.DOTALL)

print(f"Found {len(scripts)} script blocks.")
for i, s in enumerate(scripts):
    with open(f'scratch/script_{i}.js', 'w', encoding='utf-8') as sf:
        sf.write(s)
    res = subprocess.run(['node', '-c', f'scratch/script_{i}.js'], capture_output=True, text=True)
    print(f"Script {i} syntax check exit code: {res.returncode}")
    if res.returncode != 0:
        print(res.stderr)
