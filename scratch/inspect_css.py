import re

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

# Extract <style> ... </style>
match = re.search(r'<style>(.*?)</style>', text, re.DOTALL)
if match:
    css = match.group(1)
    print(f"Total CSS length: {len(css)} characters")
    selectors = re.findall(r'([.#a-zA-Z0-9_\-:\s,>+~]+)\s*\{', css)
    print(f"Total CSS rule selectors found: {len(selectors)}")
    # Print sample selectors
    print("Sample selectors:")
    for s in selectors[:25]:
        print("  ", s.strip())

