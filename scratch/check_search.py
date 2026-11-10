with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

print("signalSearchInput present?", "signalSearchInput" in text)

