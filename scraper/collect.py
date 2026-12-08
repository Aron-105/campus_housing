"""Collect advertised bedrooms from public Moo Housing property pages."""
import argparse, hashlib, io, json, math, re, time
from collections import Counter
from datetime import date, datetime, timedelta
from pathlib import Path
from urllib.robotparser import RobotFileParser
from zoneinfo import ZoneInfo

import requests
from bs4 import BeautifulSoup
from PIL import Image, ImageOps

BASE = 'https://www.moohousing.com'
TODAY = datetime.now(ZoneInfo('America/Los_Angeles')).date()
SESSION = requests.Session()
SESSION.headers['User-Agent'] = 'HomeSC-ACAD276/1.0 (USC student housing class project)'
AMENITIES = {'Fully Furnished':'Furnished', 'Parking':'Parking Available',
             'Pet Friendly':'Pets Allowed', 'In-Unit W/D':'In-Unit Laundry',
             'AC':'Air Conditioning', 'Gym':'Gym', 'Elevator':'Elevator'}


def distance(lat, lng):
    a, b = map(math.radians, (lat, 34.0224))
    h = math.sin((a-b)/2)**2 + math.cos(a)*math.cos(b)*math.sin(math.radians(lng+118.2851)/2)**2
    return 12742000 * math.asin(math.sqrt(h))


def fetch(url):
    time.sleep(.4)
    r = SESSION.get(url, timeout=20, allow_redirects=False)
    if r.status_code != 200:
        raise ValueError(f'HTTP {r.status_code}')
    return r.content


def parse(html):
    page = BeautifulSoup(html, 'html.parser')
    # Only read the JSON already rendered for the property and floor-plan cards.
    data = ''.join(json.loads(s.string.split('push(', 1)[1][:-1])[1]
                   for s in page.select('script') if (s.string or '').startswith('self.__next_f.push([1,'))
    def payload(key, start):
        for m in re.finditer('"'+key+'":'+re.escape(start), data):
            obj = json.JSONDecoder().raw_decode(data[m.start()+len(key)+3:])[0]
            if key == 'units' or isinstance(obj.get('coordinates'), dict):
                return obj
        raise ValueError('missing '+key)
    now = set()
    for status in page.find_all(string='Available Now'):
        card = next((a for a in status.parents if a.find('h3')), None)
        if card:
            now.add((card.h3.get_text(strip=True), ''.join(status.parent.parent.parent.stripped_strings)))
    return payload('property','{'), payload('units','[{'), ' '.join(page.stripped_strings), now


def photos(p, folder):
    found, hashes = [], set()
    for url in dict.fromkeys([p['coverImage'], *p['images']]):
        if not isinstance(url,str) or not url.startswith('https://images.ctfassets.net/') or re.search('floor.?plan|placeholder|logo|rendering', url, re.I):
            continue
        url = requests.utils.requote_uri(url.split('?')[0])+'?w=1000&fm=jpg&q=82'
        try:
            im = Image.open(io.BytesIO(fetch(url)))
            if min(im.size)<360 or max(im.size)>5000 or len(url)>500:
                continue
            im.load()
            digest = hashlib.sha256(im.tobytes()).digest()
            if digest in hashes:
                continue
            hashes.add(digest)
            if folder:
                ImageOps.fit(im.convert('RGB'),(155,100)).save(folder/f"{p['id']}-{len(found)}.jpg")
            found.append(url)
            if len(found)==3:
                break
        except (OSError, ValueError, requests.RequestException):
            continue
    return found


def basis(room):
    if room.lower() == 'whole unit':
        return 'Per Unit'
    if re.fullmatch(r'(?:Room |Rm ?|FL)\d[\d R-]*',room,re.I):
        return 'Per Bedroom'
    raise ValueError('Ambiguous price basis')


def extract(p, units, body, now, url, rejected):
    address = re.fullmatch(r'(.+?),\s*Los Angeles,\s*CA\s*(\d{5})', p['fullAddress'].strip(), re.I)
    lat, lng = p['coordinates']['lat'], p['coordinates']['lng']
    meters = distance(lat,lng)
    if not address or 'USC' not in p['areas'] or meters>3218.688 or not url.endswith('/'+p['id']):
        raise ValueError('address or radius')
    if not p.get('description') or 'Available Rooms' not in body or not re.search(r'private (?:bed)?rooms?\b|private (?:bed)?room[s]?\s*\&|individual bedrooms?',body,re.I):
        raise ValueError('no explicit private rooms or description')
    amenities = sorted({AMENITIES[x] for x in p['amenities'] if x in AMENITIES})
    rows=[]
    for u in units:
        for r in u.get('rooms') or []:
            try:
                when = date.fromisoformat(r['availableDate'])
                price = r['price']
                if not (type(price) in (int,float) and 300<=price<=10000 and price*100==round(price*100)
                        and u['bedrooms']>=1 and u['bathrooms']>0 and u['name'].strip() and str(r['id']).strip()
                        and not r.get('unavailable') and when<=TODAY+timedelta(days=365)):
                    raise ValueError()
                room = str(r['id']).strip()
                room = ('Room ' if room.isdigit() else '')+room
                if when<TODAY and (u['name'].strip(),f'{room}${price}Available Now') not in now:
                    raise ValueError()
                label = ' '.join(u['name'].split())+' · '+room
                label = re.sub(r'(/\d)W ',r'\1 W ',label)
                if len(label)>50 or re.search('shared room|shared bedroom', label,re.I):
                    raise ValueError()
                rows.append(dict(basis=basis(room),key=u['contentfulId']+'/'+room,label=label, beds=u['bedrooms'],
                                 baths=u['bathrooms'], rent=price, available=str(when), sqft=u.get('squareFeet')))
            except (TypeError,KeyError,ValueError):
                rejected['invalid or outside 12-month window']+=1
    return dict(slug=p['id'], name=p['name'].strip(), street=address[1], zip=address[2], url=url,
                lat=lat,lng=lng,meters=round(meters),amenities=amenities,rows=rows)


def main():
    ap=argparse.ArgumentParser()
    ap.add_argument('output',type=Path)
    ap.add_argument('--preview',action='store_true')
    args=ap.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    rules=RobotFileParser()
    rules.parse(fetch(BASE+'/robots.txt').decode().splitlines())
    urls=re.findall(r'<loc>(https://www.moohousing.com/properties/[a-z0-9-]+)</loc>',fetch(BASE+'/sitemap.xml').decode())
    if not urls: raise SystemExit('No property URLs found')
    rejected=Counter()
    buildings=[]
    seen=set()
    count=0
    for url in dict.fromkeys(urls):
        if not rules.can_fetch(SESSION.headers['User-Agent'],url): continue
        try:
            p,units,body,now=parse(fetch(url))
            n=sum(len(u.get('rooms') or []) for u in units)
            count+=n
            try:
                b=extract(p,units,body,now,url,rejected)
            except ValueError as e:
                rejected[str(e)]+=n
                print(url, n, e, flush=True)
                continue
            if not b['rows']: continue
            b['photos']=photos(p,args.output if args.preview else None)
            if len(b['photos'])<2:
                rejected['insufficient photos']+=len(b['rows'])
                continue
            valid=[]
            for row in b['rows']:
                if row['key'] in seen or row['label'].casefold() in seen:
                    rejected['duplicate']+=1
                    continue
                seen.update([row['key'],row['label'].casefold()])
                valid.append(row)
            if valid:
                b['rows']=sorted(valid,key=lambda x:(x['available'],x['rent'],x['label']))
                buildings.append(b)
                print(b['slug'],len(valid),b['meters'],b['amenities'],flush=True)
        except (ValueError,KeyError,TypeError,requests.RequestException) as e:
            print(url,'page skipped',str(e)[:100],flush=True)
            rejected['page errors']+=1
    # Round robin so large complexes do not crowd out other addresses.
    selected=[(b,r) for i in range(max((len(b['rows']) for b in buildings),default=0))
              for b in buildings for r in b['rows'][i:i+1]]
    keep={r['key'] for b,r in selected[:100]}
    for b in buildings: b['rows']=[r for r in b['rows'] if r['key'] in keep]
    result=dict(checked=str(TODAY),collected=count,rejected=dict(rejected),over_limit=len(selected)-len(keep),
                selected=len(keep),properties=[b for b in buildings if b['rows']])
    print({k:v for k,v in result.items() if k!='properties'})
    (args.output/'batch.json').write_text(json.dumps(result,indent=2,ensure_ascii=False))
    if not keep: raise SystemExit('No qualifying listings')


if __name__=='__main__':
    main()
