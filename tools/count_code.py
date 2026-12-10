"""Воспроизводимая оценка строк приложения, без CSS, SQL, тестов, seed и config."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
files = sorted([*root.glob('app/*.php'), *root.glob('public/**/*.php'), *root.glob('public/**/*.js')])
physical = counted = 0
for path in files:
    if path.name in {'seed.php', 'config.example.php', 'config.php'}:
        continue
    lines = path.read_text(encoding='utf-8').splitlines()
    number = 0
    for raw in lines:
        line = raw.strip()
        if not line or line.startswith(('//', '/*', '*', '<!--', '# ')):
            continue
        if re.fullmatch(r'[\s{}();\[\],<>?=/!\-]+|<\?php|\?>', line):
            continue
        number += 1
    physical += len(lines)
    counted += number
    print(f'{str(path.relative_to(root)):35} {len(lines):5} {number:5}')
print(f'TOTAL physical={physical}; counted={counted}')
