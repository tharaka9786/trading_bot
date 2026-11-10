import re

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

match = re.search(r'<style>(.*?)</style>', text, re.DOTALL)
if match:
    css = match.group(1)
    selectors = [s.strip().replace('\n', ' ') for s in re.findall(r'([^{]+)\{', css) if not s.strip().startswith('@')]
    print(f"Total selectors: {len(selectors)}")
    # Print distinct selector groups
    for s in selectors:
        if any(w in s for w in ['.metric-card', '.signal-card', '.perf-', '.ai-', '.ticker-', '.view-mode', '.compact-table', '.filters', '.heartbeat', '.header', '.htf-']):
            print("  ", s)

