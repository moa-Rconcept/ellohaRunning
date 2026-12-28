from pathlib import Path
import re, shutil, subprocess, tempfile

html=(Path(__file__).resolve().parents[1]/'site/index.html').read_text()
funcs=['registeredCount','isEngaged','wantsToRun','participationMatches','filtered']
script="\n".join(re.search(r'function '+name+r'\([^\n]*',html)[0] for name in funcs)
script += r"""
const today='2026-12-28',mine=r=>r.votes.find(v=>v.mine),upcoming=r=>r.date>=today,ready=r=>false,fmt=r=>['10 km'],normalizeCity=x=>x.toLowerCase();
const controls={search:{value:''},month:{value:'all'},city:{value:'all'},distanceFilter:{value:'all'},confirmed:{checked:false},engagementFilter:{value:'all'}};
const $=q=>controls[q.slice(1)];let type='all',page='all';
const make=(id,choice,approved,registered,date='2027-01-03',own=true)=>({id,date,approved,type:'Route',city:'Bompas',title:id,formats:'10 km',votes:choice?[{choice,mine:own,registered}]:[]});
const state={races:[make('intent','yes',false,false),make('approved','yes',true,false),make('paid','yes',true,true),make('invalid','yes',false,true),make('maybe','maybe',false,false),make('no','no',false,false),make('other','yes',true,true,'2027-01-03',false),make('past','yes',true,true,'2026-12-01')]};
function check(actual,expected){if(JSON.stringify(actual)!==JSON.stringify(expected))throw Error(JSON.stringify({actual,expected}))}
function filteredIds(filter){controls.engagementFilter.value=filter;return filtered().map(r=>r.id)}
check(filteredIds('intent'),['intent','approved','invalid']);check(filteredIds('registered'),['paid']);check(filteredIds('maybe'),['maybe']);check(filteredIds('all'),['intent','approved','paid','invalid','maybe','no','other']);
check(registeredCount(state.races[2]),1);check(registeredCount(state.races[3]),0);
controls.month.value='2027-02';check(filteredIds('registered'),[]);
"""
runner=shutil.which('node') or '/System/Library/Frameworks/JavaScriptCore.framework/Versions/A/Helpers/jsc'
with tempfile.TemporaryDirectory() as d:
    path=Path(d)/'participation.js';path.write_text(script)
    subprocess.run([runner,str(path)],check=True)
print('OK : intentions distinctes des inscriptions confirmées, filtres et accord requis.')
