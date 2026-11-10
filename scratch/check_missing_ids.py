import re

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    content = f.read()

ids_html = set(re.findall(r'id=["\']([a-zA-Z0-9_\-]+)["\']', content))
js_ids = set(re.findall(r'getElementById\(["\']([a-zA-Z0-9_\-]+)["\']\)', content))

missing = js_ids - ids_html
print("Missing HTML IDs from getElementById calls:")
for m in sorted(list(missing)):
    print(f"  - {m}")
if not missing:
    print("  ALL JS IDs are defined in the HTML markup!")

