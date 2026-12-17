#!/usr/bin/env python3
"""Génère database/database.sql à partir de l'export OpenStreetMap (antananarivo_bus.sql).

Usage : python3 tools/build_database.py chemin/vers/antananarivo_bus.sql
Étapes : lecture -> regroupement des arrêts en stations -> reconstruction de l'ordre
des arrêts de chaque ligne -> écriture du schéma et des données.
"""
import re, sys, math, collections, unicodedata, os

SRC = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), '..', 'database', 'source', 'antananarivo_bus.sql')
OUT = os.path.join(os.path.dirname(__file__), '..', 'database', 'database.sql')
CENTRE = (-18.9100, 47.5250)  # Analakely, pour orienter les lignes sans origine connue


def dist(a, b):
    la = math.radians((a[0] + b[0]) / 2)
    return math.hypot((a[1] - b[1]) * 111320 * math.cos(la), (a[0] - b[0]) * 110574)


def norm(s):
    if not s:
        return ''
    s = unicodedata.normalize('NFD', s.lower())
    s = ''.join(c for c in s if unicodedata.category(c) != 'Mn')
    return re.sub(r'[^a-z0-9]+', ' ', s).strip()


def load(path):
    t = open(path, encoding='utf-8').read()
    q = lambda x: None if x == 'NULL' else x[1:-1].replace("''", "'")
    stops = {}
    for m in re.finditer(r"^\((\d+), (NULL|'(?:[^']|'')*'), ([\d.\-]+), ([\d.\-]+)\)", t, re.M):
        stops[int(m.group(1))] = (q(m.group(2)), float(m.group(4)), float(m.group(3)))
    i2, i3 = t.index('INSERT INTO route'), t.index('INSERT INTO stop_route')
    S = "(NULL|'(?:[^']|'')*')"
    routes = {}
    for m in re.finditer(r"^\((\d+), " + ", ".join([S] * 5) + r"\)", t[i2:i3], re.M):
        routes[int(m.group(1))] = [q(x) for x in m.groups()[1:]]
    sr = collections.defaultdict(list)
    for m in re.finditer(r"^\((\d+), (\d+), '([^']*)'\)", t[i3:], re.M):
        sr[int(m.group(2))].append(int(m.group(1)))
    return stops, routes, sr


def find_candidates(ids, stops, label):
    n = norm(label)
    if not n:
        return []
    return [i for i in ids if norm(stops[i][0]) and (n in norm(stops[i][0]) or norm(stops[i][0]) in n)]


def order_route(ids, stops, origin, destination):
    """Ordre des arrêts : extrémités par noms, puis plus proche voisin + 2-opt."""
    P = lambda i: stops[i][1:]
    n = len(ids)
    if n <= 2:
        return ids[:]
    S, E = find_candidates(ids, stops, origin), find_candidates(ids, stops, destination)
    pairs = [(s, e) for s in S for e in E if s != e]
    if pairs:
        start, end = max(pairs, key=lambda p: dist(P(p[0]), P(p[1])))
    elif S or E:
        known = (S or E)[0]
        far = max((i for i in ids if i != known), key=lambda i: dist(P(known), P(i)))
        start, end = (known, far) if S else (far, known)
    else:
        a, b = max(((x, y) for x in ids for y in ids if x < y), key=lambda p: dist(P(p[0]), P(p[1])))
        start, end = (a, b) if dist(P(a), CENTRE) <= dist(P(b), CENTRE) else (b, a)
    rest = [i for i in ids if i not in (start, end)]
    path, cur = [start], start
    while rest:
        nxt = min(rest, key=lambda i: dist(P(cur), P(i)))
        path.append(nxt); rest.remove(nxt); cur = nxt
    path.append(end)
    improved = True
    while improved:
        improved = False
        for i in range(1, n - 2):
            for j in range(i + 1, n - 1):
                a, b, c, d = path[i - 1], path[i], path[j], path[j + 1]
                if dist(P(a), P(c)) + dist(P(b), P(d)) < dist(P(a), P(b)) + dist(P(c), P(d)) - 1:
                    path[i:j + 1] = path[i:j + 1][::-1]; improved = True
    return path


def build_stations(used, stops):
    """Union-find : <=100 m, ou même nom (normalisé) à <=400 m."""
    parent = {i: i for i in used}
    def find(x):
        while parent[x] != x:
            parent[x] = parent[parent[x]]; x = parent[x]
        return x
    ids = sorted(used)
    for a_i, a in enumerate(ids):
        for b in ids[a_i + 1:]:
            d = dist(stops[a][1:], stops[b][1:])
            if d <= 100 or (d <= 400 and norm(stops[a][0]) and norm(stops[a][0]) == norm(stops[b][0])):
                parent[find(a)] = find(b)
    groups = collections.defaultdict(list)
    for i in ids:
        groups[find(i)].append(i)
    named = [(i, stops[i][0], stops[i][1:]) for i in ids if stops[i][0]]
    stations = []
    for sid, members in enumerate(sorted(groups.values(), key=min), start=1):
        names = collections.Counter(stops[m][0] for m in members if stops[m][0])
        lat = sum(stops[m][1] for m in members) / len(members)
        lon = sum(stops[m][2] for m in members) / len(members)
        if names:
            name = sorted(names.items(), key=lambda kv: (-kv[1], len(kv[0])))[0][0]
        else:
            near = min(named, key=lambda x: dist((lat, lon), x[2]))
            name = 'Près de ' + near[1]
        stations.append((sid, name, lat, lon, members))
    return stations


def write_report(stops, routes, sr, lines, ordered, stations, st_of, path):
    """Rapport de qualité des données : liste ce qu'il faut compléter ou corriger."""
    R = []
    add = R.append
    add("RAPPORT DE QUALITÉ DES DONNÉES (généré par tools/build_database.py)")
    add("")
    excluded = [(rid, v[0], v[1]) for rid, v in routes.items() if rid not in lines]
    add(f"1. Routes exclues (moins de 2 arrêts) : {len(excluded)}")
    for rid, ref, name in excluded:
        add(f"   - route {rid} : {ref} / {name}")
    add("")
    long_seg = []
    for rid, path_ids in ordered.items():
        seg = max(dist(stops[a][1:], stops[b][1:]) for a, b in zip(path_ids, path_ids[1:]))
        if seg > 2000:
            long_seg.append((seg, rid))
    add(f"2. Lignes avec un trou > 2 km entre deux arrêts consécutifs (arrêts manquants ou ordre faux) : {len(long_seg)}")
    for seg, rid in sorted(long_seg, reverse=True):
        add(f"   - {seg / 1000:.1f} km : route {rid} {lines[rid][0]} / {lines[rid][1]}")
    add("")
    by_ref = collections.defaultdict(set)
    for rid, (ref, name, *_rest) in lines.items():
        m = re.search(r'(?:_|\s)([AR])\s*$', name or '')
        by_ref[ref].add(m.group(1) if m else '?')
    alone = sorted(r for r, d in by_ref.items() if d in ({'A'}, {'R'}))
    add(f"3. Lignes avec un seul sens renseigné (aller OU retour manquant) : {len(alone)}")
    add("   " + ", ".join(alone))
    add("")
    no_od = sorted({v[0] for rid, v in lines.items() if not v[3] or not v[4]})
    add(f"4. Lignes sans origine ou destination : {len(no_od)}")
    add("   " + ", ".join(no_od))
    add("")
    unnamed = [s for s in stations if s[1].startswith('Près de ')]
    add(f"5. Stations sans aucun nom (nom provisoire « Près de ... ») : {len(unnamed)}")
    for sid, name, lat, lon, _m in unnamed:
        add(f"   - station {sid} ({lat:.5f}, {lon:.5f}) {name}")
    add("")
    # composantes connexes : lignes + marche <= 300 m
    adj = collections.defaultdict(set)
    for ids in ordered.values():
        for a, b in zip(ids, ids[1:]):
            adj[st_of[a]].add(st_of[b]); adj[st_of[b]].add(st_of[a])
    for i, a in enumerate(stations):
        for b in stations[i + 1:]:
            if abs(a[2] - b[2]) < 0.003 and dist((a[2], a[3]), (b[2], b[3])) <= 300:
                adj[a[0]].add(b[0]); adj[b[0]].add(a[0])
    comp, k = {}, 0
    for s in stations:
        if s[0] in comp:
            continue
        k += 1; comp[s[0]] = k; stack = [s[0]]
        while stack:
            x = stack.pop()
            for y in adj[x]:
                if y not in comp:
                    comp[y] = k; stack.append(y)
    sizes = collections.Counter(comp.values())
    main = sizes.most_common(1)[0][0]
    add(f"6. Réseau : {len(sizes)} sous-réseau(x) non reliés entre eux ; principal = {sizes[main]} stations sur {len(stations)}")
    for s in stations:
        if comp[s[0]] != main:
            add(f"   - hors réseau principal : station {s[0]} {s[1]}")
    add("")
    used = {i for ids in ordered.values() for i in ids}
    sources = {i for ids in sr.values() for i in ids}
    add(f"7. Arrêts du fichier source jamais utilisés par une ligne : {len(set(stops) - sources)} (ignorés)")
    open(path, 'w', encoding='utf-8').write("\n".join(R) + "\n")


def esc(v):
    if v is None:
        return 'NULL'
    return "'" + str(v).replace('\\', '\\\\').replace("'", "''") + "'"


def main():
    stops, routes, sr = load(SRC)
    lines, used = {}, set()
    for rid, (ref, name, operator, origin, dest) in routes.items():
        ids = list(dict.fromkeys(i for i in sr[rid] if i in stops))
        if len(ids) < 2:
            continue
        lines[rid] = (ref, name, operator, origin, dest, ids)
        used.update(ids)
    stations = build_stations(used, stops)
    st_of = {m: s[0] for s in stations for m in s[4]}

    ordered, worst = {}, []
    for rid, (ref, name, operator, origin, dest, ids) in lines.items():
        path = order_route(ids, stops, origin, dest)
        compact = [path[0]]  # fusionne les arrêts consécutifs d'une même station
        for i in path[1:]:
            if st_of[i] != st_of[compact[-1]]:
                compact.append(i)
        ordered[rid] = compact
        seg = max(dist(stops[a][1:], stops[b][1:]) for a, b in zip(compact, compact[1:]))
        worst.append((seg, ref, name, len(compact)))

    out = []
    w = out.append
    w("-- TanaBus : généré par tools/build_database.py (données OpenStreetMap, licence ODbL)")
    w("SET NAMES utf8mb4;")
    w("CREATE DATABASE IF NOT EXISTS tanabus CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;")
    w("USE tanabus;\nSET FOREIGN_KEY_CHECKS=0;")
    for t in ['login_attempts', 'recent_routes', 'favorite_routes', 'users', 'line_stops', 'bus_lines', 'bus_stops', 'stations']:
        w(f"DROP TABLE IF EXISTS {t};")
    w("SET FOREIGN_KEY_CHECKS=1;")
    w("""
CREATE TABLE stations (
  id INT PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  latitude DOUBLE NOT NULL,
  longitude DOUBLE NOT NULL,
  INDEX idx_stations_name (name)
) ENGINE=InnoDB;

CREATE TABLE bus_stops (
  id BIGINT PRIMARY KEY,
  station_id INT NOT NULL,
  name VARCHAR(200) NULL,
  latitude DOUBLE NOT NULL,
  longitude DOUBLE NOT NULL,
  FOREIGN KEY (station_id) REFERENCES stations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bus_lines (
  id BIGINT PRIMARY KEY,
  line_number VARCHAR(50) NOT NULL,
  label VARCHAR(300) NOT NULL,
  operator VARCHAR(200) NULL,
  origin VARCHAR(200) NULL,
  destination VARCHAR(200) NULL,
  direction ENUM('aller','retour','inconnu') NOT NULL DEFAULT 'inconnu',
  INDEX idx_lines_number (line_number)
) ENGINE=InnoDB;

CREATE TABLE line_stops (
  id INT AUTO_INCREMENT PRIMARY KEY,
  line_id BIGINT NOT NULL,
  stop_id BIGINT NOT NULL,
  stop_order SMALLINT NOT NULL,
  distance_m INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_line_order (line_id, stop_order),
  UNIQUE KEY uq_line_stop (line_id, stop_id),
  FOREIGN KEY (line_id) REFERENCES bus_lines(id) ON DELETE CASCADE,
  FOREIGN KEY (stop_id) REFERENCES bus_stops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE favorite_routes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  departure_station_id INT NOT NULL,
  destination_station_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fav (user_id, departure_station_id, destination_station_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (departure_station_id) REFERENCES stations(id) ON DELETE CASCADE,
  FOREIGN KEY (destination_station_id) REFERENCES stations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recent_routes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  departure_station_id INT NOT NULL,
  destination_station_id INT NOT NULL,
  searched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recent (user_id, departure_station_id, destination_station_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (departure_station_id) REFERENCES stations(id) ON DELETE CASCADE,
  FOREIGN KEY (destination_station_id) REFERENCES stations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts (email, ip, attempted_at)
) ENGINE=InnoDB;
""")
    w("INSERT INTO stations (id, name, latitude, longitude) VALUES")
    w(",\n".join(f"({s[0]}, {esc(s[1])}, {s[2]:.7f}, {s[3]:.7f})" for s in stations) + ";")
    used_final = sorted({i for p in ordered.values() for i in p})
    w("INSERT INTO bus_stops (id, station_id, name, latitude, longitude) VALUES")
    w(",\n".join(f"({i}, {st_of[i]}, {esc(stops[i][0])}, {stops[i][1]:.7f}, {stops[i][2]:.7f})" for i in used_final) + ";")
    rows_l, rows_s = [], []
    for rid, (ref, name, operator, origin, dest, _) in lines.items():
        m = re.search(r'(?:_|\s)([AR])\s*$', name or '')
        direction = {'A': 'aller', 'R': 'retour'}.get(m.group(1) if m else '', 'inconnu')
        label = ref + (f" : {origin} → {dest}" if origin and dest else '')
        rows_l.append(f"({rid}, {esc(ref)}, {esc(label)}, {esc(operator)}, {esc(origin)}, {esc(dest)}, '{direction}')")
        prev = None
        for k, i in enumerate(ordered[rid], start=1):
            d = 0 if prev is None else round(dist(stops[prev][1:], stops[i][1:]))
            rows_s.append(f"({rid}, {i}, {k}, {d})")
            prev = i
    w("INSERT INTO bus_lines (id, line_number, label, operator, origin, destination, direction) VALUES")
    w(",\n".join(rows_l) + ";")
    w("INSERT INTO line_stops (line_id, stop_id, stop_order, distance_m) VALUES")
    w(",\n".join(rows_s) + ";")
    open(OUT, 'w', encoding='utf-8').write("\n".join(out) + "\n")
    write_report(stops, routes, sr, lines, ordered, stations, st_of, os.path.join(os.path.dirname(OUT), 'data_report.txt'))
    print(f"stations={len(stations)} arrêts={len(used_final)} lignes={len(lines)} liaisons={len(rows_s)}")
    worst.sort(reverse=True)
    print("segments les plus longs (m, ligne, nom, nb arrêts) :")
    for x in worst[:12]:
        print(f"  {x[0]:7.0f}  {x[1]:<22} {x[2]}  ({x[3]})")
    print("lignes avec segment > 2 km :", sum(1 for x in worst if x[0] > 2000), "/", len(worst))


main()
