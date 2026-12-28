from pathlib import Path
import hashlib,json,re
root=Path(__file__).resolve().parents[1]
html=(root/'site/index.html').read_text()
baseline=json.loads((root/'tests/visual-baseline.json').read_text())
races=json.loads(re.search(r'const DEMO_SEED\s*=\s*(\[.*?\]);',html)[1])
by_id={r['id']:r for r in races}
assert set(baseline['races']) <= set(by_id),'Course disparue'
for race_id, url in baseline['posters'].items():
    race=by_id[race_id]
    assert url in [race.get('poster'),*race.get('posterAlternates',[])],f'Affiche perdue: {race_id}'
for asset, digest in baseline['assets'].items():
    assert asset in html,f'Référence visuelle perdue: {asset}'
    assert hashlib.sha256((root/'site'/asset).read_bytes()).hexdigest()==digest,f'Visuel modifié: {asset}'
print(f"OK : {len(races)} courses, {len(baseline['posters'])} affiches conservées, {len(baseline['assets'])} visuels vérifiés.")

catalog=json.loads((root/'site/api/catalog.json').read_text())
assert catalog==races,'Catalogue API différent du calendrier de référence'
assert all(not r.get('votes') and not r.get('coord') for r in catalog),'Données individuelles dans le catalogue public'
print('Catalogue API identique, aucune donnée individuelle dans le catalogue public.')
