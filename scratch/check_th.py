import re

with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

m = re.search(r'<table id="signalsTable".*?</thead>', text, re.DOTALL)
if m:
    print(m.group(0))

