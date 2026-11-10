import sys
sys.stdout.reconfigure(encoding='utf-8')

with open('assets/js/live_core.js', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

import re
m1 = re.search(r'function ensureNewsBannerStyles.*?function syncNewsBanner', text, re.DOTALL)
if m1:
    print("m1:\n", m1.group(0)[:300])

m2 = re.search(r'function processSignalAlerts.*?function pollLiveTelemetry', text, re.DOTALL)
if m2:
    print("m2:\n", m2.group(0)[:300])

