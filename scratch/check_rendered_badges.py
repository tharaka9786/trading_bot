import urllib.request
import re
import sys
sys.stdout.reconfigure(encoding='utf-8')

with urllib.request.urlopen('http://localhost/Trading_bot/index.php') as resp:
    html = resp.read().decode('utf-8')

print("Page HTML size:", len(html))

badges = re.findall(r'<span class="badge-outcome[^>]*>.*?</span>', html)
print(f"Total badge-outcome found in rendered HTML: {len(badges)}")
# Count distinct types
from collections import Counter
counts = Counter(badges)
for b, count in counts.items():
    print(f"  Count: {count:3d} | {b}")
