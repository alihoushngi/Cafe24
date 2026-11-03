#!/usr/bin/env python3
"""Build uploadable JSON from reviewed menu data and web-ready supplied images."""
import base64
import json
from pathlib import Path

root = Path(__file__).resolve().parents[1]
source = root / 'assets/menu/2026-11-04'
data = json.loads((source / 'catalog.json').read_text())
keys = set()
for row in data['products']:
    assert row['key'] not in keys
    keys.add(row['key'])
    assert row['status'] == 'draft' or isinstance(row['price_toman'], int)
    path = (source / row.pop('image_file')).resolve()
    assert path.is_relative_to(source.resolve())
    row['image'] = {'base64': base64.b64encode(path.read_bytes()).decode('ascii')}
    row.pop('source_file')
    row.pop('source_photo')
target = root / 'dist/cafe24-menu-2026-11-04.json'
target.parent.mkdir(exist_ok=True)
target.write_text(json.dumps(data, ensure_ascii=False, separators=(',', ':')))
print(f'{len(keys)} items; {target.stat().st_size:,} bytes: {target}')
