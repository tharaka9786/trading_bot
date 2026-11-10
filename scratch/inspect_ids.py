import re

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    content = f.read()

# Extract all IDs in HTML
ids_html = set(re.findall(r'id=["\']([a-zA-Z0-9_\-]+)["\']', content))

# Extract all getElementById or $('#...') in JS
js_ids = set(re.findall(r'getElementById\(["\']([a-zA-Z0-9_\-]+)["\']\)', content))
js_ids_query = set(re.findall(r'querySelector\(["\']#([a-zA-Z0-9_\-]+)["\']\)', content))

print(f"Total HTML IDs found: {len(ids_html)}")
print(f"Total JS getElementById IDs: {len(js_ids)}")
print(f"Total JS querySelector IDs: {len(js_ids_query)}")

all_js_ids = sorted(list(js_ids | js_ids_query))
print("\nJS referenced IDs:")
for i in all_js_ids:
    print(f"  - {i}")

