"""Verify a published stable asset against its Git tag and update the native update feed."""
import base64,hashlib,json,os,re,subprocess,sys,urllib.request,zipfile
from pathlib import Path
REPO='miraqlum/miraqlum-operator-extra'
SLUG='miraqlum-operator-extra'
def api(method,path,data=None):
    req=urllib.request.Request('https://api.github.com/repos/'+REPO+path,method=method,data=json.dumps(data).encode() if data is not None else None,headers={'Accept':'application/vnd.github+json','Content-Type':'application/json','Authorization':'Bearer '+os.environ['GH_TOKEN'],'X-GitHub-Api-Version':'2022-11-28'})
    with urllib.request.urlopen(req,timeout=60) as r:return json.load(r)
def git(*args):return subprocess.check_output(['git',*args])
def main():
    tag=sys.argv[1];assert re.fullmatch(r'v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)',tag)
    version=tag[1:];release=api('GET','/releases/tags/'+tag)
    assert not release['draft'] and not release['prerelease'] and release['tag_name']==tag
    assert api('GET','/releases/latest')['tag_name']==tag
    name=SLUG+'-'+version+'.zip';assets=[a for a in release['assets'] if a['name']==name];assert len(assets)==1
    package='https://github.com/'+REPO+'/releases/download/'+tag+'/'+name
    assert assets[0]['browser_download_url']==package and assets[0]['size']<=16*1024*1024
    with urllib.request.urlopen(package,timeout=90) as r:payload=r.read(16*1024*1024+1)
    assert len(payload)==assets[0]['size']
    import io
    with zipfile.ZipFile(io.BytesIO(payload)) as z:
        names=z.namelist();assert len(names)==len(set(names))
        tracked=git('ls-tree','-r','--name-only',tag,'--','plugin/'+SLUG).decode().splitlines()
        expected={n.removeprefix('plugin/') for n in tracked}
        assert set(names)==expected
        for n in names:assert z.read(n)==git('show',tag+':plugin/'+n),n
        main=z.read(SLUG+'/'+SLUG+'.php').decode();assert re.search(r'^ \* Version: '+re.escape(version)+r'\s*$',main,re.M)
    feed={'slug':SLUG,'version':version,'bytes':len(payload),'sha256':hashlib.sha256(payload).hexdigest(),'package':package}
    try:old=api('GET','/contents/stable.json?ref=main')
    except urllib.error.HTTPError as e:
        if e.code!=404:raise
        old=None
    if old:
        current=json.loads(base64.b64decode(old['content']))
        assert tuple(map(int,current['version'].split('.'))) <= tuple(map(int,version.split('.'))),'Refusing update-feed downgrade'
        if current==feed:print('Verified stable release; update feed already matches.');return
        assert current['version']!=version,'Published version must be immutable'
    update={'message':'Update stable feed for '+tag,'branch':'main','content':base64.b64encode((json.dumps(feed,indent=2)+'\n').encode()).decode()}
    if old:update['sha']=old['sha']
    api('PUT','/contents/stable.json',update)
    print('Verified stable release and updated feed for '+tag)
if __name__=='__main__':main()
