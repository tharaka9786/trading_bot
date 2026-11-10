import time
import urllib.request

t0 = time.time()
with urllib.request.urlopen('http://localhost/Trading_bot/api/live_feed.php') as resp:
    data = resp.read()
elapsed_ms = (time.time() - t0) * 1000
print(f"live_feed.php response time: {elapsed_ms:.1f} ms, status: {resp.status}, size: {len(data)} bytes")

