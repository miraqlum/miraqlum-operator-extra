"""Verify a published stable asset against its Git tag and update the native update feed."""
import base64,hashlib,json,os,re,subprocess,sys,urllib.request,zipfile
from pathlib import Path
REPO='miraqlum/miraqlum-operator-extra'
SLUG='miraqlum-operator-extra'
def api(method,path,data=None):
    req=urllib.request.Request('https://api.github.com/repos/'+REPO+path,method=method,data=json.dumps(data).encode() if data is not None else None,headers={'Accept':'application/vnd.github+json','Content-Type':'application/json','Authorization':'Bearer '+os.environ['GH_TOKEN'],'X-GitHub-Api-Version':'2022-11-28'})
    with urllib.request.urlopen(req,timeout=60) as r:return json.load(r)
def git(*args):return subprocess.check_output(['git',*args])

def verify_stable_alias(release, payload):
    name = SLUG + '.zip'
    assets = [asset for asset in release['assets'] if asset['name'] == name]
    if not assets:
        if release.get('immutable'):
            raise RuntimeError('Attach both ZIP names to the release draft before publishing.')
        release_id = int(release['id'])
        url = f'https://uploads.github.com/repos/{REPO}/releases/{release_id}/assets?name={name}'
        request = urllib.request.Request(url, data=payload, method='POST', headers={
            'Content-Type': 'application/zip', 'Accept': 'application/vnd.github+json',
            'X-GitHub-Api-Version': '2022-11-28',
        })
        request.add_unredirected_header('Authorization', 'Bearer ' + os.environ['GH_TOKEN'])
        with urllib.request.urlopen(request, timeout=90) as response:
            assets = [json.load(response)]
    tag = release['tag_name']
    if (len(assets) != 1 or assets[0]['name'] != name or assets[0]['state'] != 'uploaded'
            or assets[0]['size'] != len(payload)
            or assets[0]['browser_download_url'] != f'https://github.com/{REPO}/releases/download/{tag}/{name}'):
        raise RuntimeError('Stable release asset metadata does not match the verified package.')
    link = f'https://github.com/{REPO}/releases/latest/download/{name}'
    with urllib.request.urlopen(link, timeout=90) as response:
        if response.read(len(payload) + 1) != payload:
            raise RuntimeError('The public stable download differs from the verified versioned ZIP.')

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
    manifest=json.loads(git('show',tag+':release-manifest.json'))
    assert all(manifest[key] == feed[key] for key in ('slug','version','bytes','sha256')) and manifest['artifact']==name,'Versioned ZIP differs from the tagged release manifest'
    # Shown in the WordPress plugin details window. Installed copies read at most 8192 bytes of this feed.
    feed.update({key:manifest['details'][key] for key in ('requires','requires_php','tested','changelog')})
    content=(json.dumps(feed,indent=2,ensure_ascii=False)+'\n').encode()
    assert len(content)<8192,'Shorten the changelog: the update feed must stay below 8 KB'
    try:old=api('GET','/contents/stable.json?ref=main')
    except urllib.error.HTTPError as e:
        if e.code!=404:raise
        old=None
    if old:
        current=json.loads(base64.b64decode(old['content']))
        assert tuple(map(int,current['version'].split('.'))) <= tuple(map(int,version.split('.'))),'Refusing update-feed downgrade'
        assert current==feed or current['version']!=version,'Published version must be immutable'
    verify_stable_alias(release, payload)
    if old and current==feed:
        print('Verified both stable downloads; update feed already matches.')
        return
    update={'message':'Update stable feed for '+tag,'branch':'main','content':base64.b64encode(content).decode()}
    if old:update['sha']=old['sha']
    api('PUT','/contents/stable.json',update)
    print('Verified stable release and updated feed for '+tag)
if __name__=='__main__':main()
