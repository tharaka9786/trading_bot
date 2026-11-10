with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if '<!DOCTYPE html>' in l:
        print(f"DOCTYPE: line {i+1}")
    elif '<head>' in l:
        print(f"<head>: line {i+1}")
    elif '<style>' in l:
        print(f"<style>: line {i+1}")
    elif '</style>' in l:
        print(f"</style>: line {i+1}")
    elif '<body>' in l:
        print(f"<body>: line {i+1}")
    elif '<div class=\"container\">' in l or '<div class="container">' in l:
        print(f"container: line {i+1}")
    elif '<script>' in l:
        print(f"<script>: line {i+1}")
    elif '</body>' in l:
        print(f"</body>: line {i+1}")

