#!/usr/bin/env python3
"""Build the Moto Trips dataset (fun road stretches + points of interest) from OSM .pbf extracts.

Usage:
    python build_dataset.py --out ../../storage/dataset data/*.osm.pbf
    python build_dataset.py --bbox 11.4,48.1,19.6,51.5 --out out/ data/czech-republic-latest.osm.pbf

Each extract is read separately (in parallel) and reduced to its curvy edges, cached next to
the .pbf as *.edges.pickle. The edges are then chained together, so roads continue across borders.
Delete the *.edges.pickle files after changing the filters or curve weights below.

Writes segments.csv and pois.csv for bin/import-dataset.php.
"""

from __future__ import annotations

import argparse
import csv
import math
import os
import pickle
import sys
import time
from array import array
from collections import defaultdict
from concurrent.futures import ProcessPoolExecutor

import osmium

WORLD = (-180.0, -90.0, 180.0, 90.0)
TAG_KEYS = ("highway", "place", "man_made", "tourism", "mountain_pass", "historic", "waterway", "natural", "amenity")

ROAD_CLASSES = {
    "primary": 0.85,
    "secondary": 1.0,
    "tertiary": 1.0,
    "unclassified": 0.9,
}
UNPAVED = {
    "unpaved", "gravel", "fine_gravel", "dirt", "earth", "ground", "grass", "sand",
    "mud", "compacted", "pebblestone", "woodchips", "rock", "clay",
}
BAD_TRACKTYPES = {"grade3", "grade4", "grade5"}
PLACE_RADIUS = {"city": 3500.0, "town": 1500.0, "village": 500.0}

# Curve classes by circumradius (m) -> weight. Same idea as adamfranco/curvature.
CURVE_WEIGHTS = ((30.0, 2.0), (60.0, 1.6), (100.0, 1.3), (175.0, 1.0))

MIN_STRETCH_M = 2500.0
MIN_EDGE_CURVY = 120.0      # weighted curve metres per km to seed or extend a stretch
MIN_POI_QUALITY = 2.0       # the app never shows less (PoiRepository::inBbox), so do not store it
MAX_TURN_DEG = 70.0         # max heading change when continuing through a junction

EARTH_R = 6371008.8


def haversine(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    p1, p2 = math.radians(lat1), math.radians(lat2)
    dp = p2 - p1
    dl = math.radians(lon2 - lon1)
    a = math.sin(dp / 2) ** 2 + math.cos(p1) * math.cos(p2) * math.sin(dl / 2) ** 2
    return 2 * EARTH_R * math.asin(min(1.0, math.sqrt(a)))


def bearing(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    p1, p2 = math.radians(lat1), math.radians(lat2)
    dl = math.radians(lon2 - lon1)
    x = math.sin(dl) * math.cos(p2)
    y = math.cos(p1) * math.sin(p2) - math.sin(p1) * math.cos(p2) * math.cos(dl)
    return (math.degrees(math.atan2(x, y)) + 360.0) % 360.0


def turn(a: float, b: float) -> float:
    d = abs(a - b) % 360.0
    return 360.0 - d if d > 180.0 else d


def circumradius(a: float, b: float, c: float) -> float:
    s = (a + b + c) / 2.0
    area_sq = s * (s - a) * (s - b) * (s - c)
    if area_sq <= 1e-9:
        return math.inf
    return (a * b * c) / (4.0 * math.sqrt(area_sq))


def curvature(lats: list[float], lons: list[float]) -> tuple[float, float]:
    """Return (length_m, weighted_curve_m) for a polyline."""
    n = len(lats)
    if n < 2:
        return 0.0, 0.0
    seg = [haversine(lats[i], lons[i], lats[i + 1], lons[i + 1]) for i in range(n - 1)]
    length = sum(seg)
    if n < 3:
        return length, 0.0
    radii = [math.inf] * (n - 1)
    for i in range(1, n - 1):
        a, b = seg[i - 1], seg[i]
        if a < 1.0 or b < 1.0:
            continue
        c = haversine(lats[i - 1], lons[i - 1], lats[i + 1], lons[i + 1])
        r = circumradius(a, b, c)
        radii[i - 1] = min(radii[i - 1], r)
        radii[i] = min(radii[i], r)
    weighted = 0.0
    for s, r in zip(seg, radii):
        for limit, w in CURVE_WEIGHTS:
            if r < limit:
                weighted += s * w
                break
    return length, weighted


def encode_polyline(lats: list[float], lons: list[float], precision: int = 5) -> str:
    factor = 10 ** precision
    out = []
    prev_lat = prev_lon = 0
    for lat, lon in zip(lats, lons):
        ilat, ilon = int(round(lat * factor)), int(round(lon * factor))
        for v in (ilat - prev_lat, ilon - prev_lon):
            v = ~(v << 1) if v < 0 else (v << 1)
            while v >= 0x20:
                out.append(chr((0x20 | (v & 0x1F)) + 63))
                v >>= 5
            out.append(chr(v + 63))
        prev_lat, prev_lon = ilat, ilon
    return "".join(out)


def simplify(lats: list[float], lons: list[float], tol_m: float = 8.0) -> tuple[list[float], list[float]]:
    """Douglas-Peucker on an equirectangular projection; keeps curves, drops noise."""
    n = len(lats)
    if n < 3:
        return lats, lons
    lat0 = math.radians(sum(lats) / n)
    xs = [math.radians(lo) * math.cos(lat0) * EARTH_R for lo in lons]
    ys = [math.radians(la) * EARTH_R for la in lats]
    keep = [False] * n
    keep[0] = keep[-1] = True
    stack = [(0, n - 1)]
    while stack:
        i, j = stack.pop()
        ax, ay, bx, by = xs[i], ys[i], xs[j], ys[j]
        dx, dy = bx - ax, by - ay
        norm = math.hypot(dx, dy) or 1e-9
        best, idx = 0.0, -1
        for k in range(i + 1, j):
            d = abs(dy * xs[k] - dx * ys[k] + bx * ay - by * ax) / norm
            if d > best:
                best, idx = d, k
        if best > tol_m and idx > 0:
            keep[idx] = True
            stack.append((i, idx))
            stack.append((idx, j))
    return [lats[k] for k in range(n) if keep[k]], [lons[k] for k in range(n) if keep[k]]


class Collector(osmium.SimpleHandler):
    def __init__(self, bbox: tuple[float, float, float, float]):
        super().__init__()
        self.bbox = bbox
        self.ways: dict[int, tuple] = {}
        self.places: list[tuple[float, float, float]] = []
        self.pois: dict[str, tuple] = {}

    def inside(self, lat: float, lon: float) -> bool:
        w, s, e, n = self.bbox
        return w <= lon <= e and s <= lat <= n

    def node(self, n):
        tags = n.tags
        if not tags or not n.location.valid():
            return
        lat, lon = n.location.lat, n.location.lon
        if not self.inside(lat, lon):
            return
        place = tags.get("place")
        if place in PLACE_RADIUS:
            self.places.append((lat, lon, PLACE_RADIUS[place]))
        self._poi("n", n.id, tags, lat, lon)

    def way(self, w):
        tags = w.tags
        hw = tags.get("highway")
        if hw in ROAD_CLASSES:
            self._road(w, hw, tags)
        elif len(tags):
            self._poi_way(w, tags)

    def _road(self, w, hw, tags):
        if tags.get("area") == "yes":
            return
        if tags.get("access") in ("no", "private") or tags.get("motor_vehicle") in ("no", "private"):
            return
        if tags.get("surface") in UNPAVED or tags.get("tracktype") in BAD_TRACKTYPES:
            return
        if tags.get("junction") == "roundabout":
            return
        ids = array("q")
        lats = array("d")
        lons = array("d")
        any_inside = False
        for nd in w.nodes:
            if not nd.location.valid():
                return
            ids.append(nd.ref)
            lats.append(nd.location.lat)
            lons.append(nd.location.lon)
            if not any_inside and self.inside(nd.location.lat, nd.location.lon):
                any_inside = True
        if not any_inside or len(ids) < 2:
            return
        oneway = tags.get("oneway") in ("yes", "1", "true", "-1")
        if tags.get("oneway") == "-1":
            ids, lats, lons = ids[::-1], lats[::-1], lons[::-1]
        self.ways[w.id] = (hw, tags.get("ref", ""), tags.get("name", ""), oneway, ids, lats, lons)

    def _poi_way(self, w, tags):
        if not poi_type(tags):
            return
        lat = lon = 0.0
        k = 0
        for nd in w.nodes:
            if nd.location.valid():
                lat += nd.location.lat
                lon += nd.location.lon
                k += 1
        if k:
            lat, lon = lat / k, lon / k
            if self.inside(lat, lon):
                self._poi("w", w.id, tags, lat, lon)

    def _poi(self, kind, oid, tags, lat, lon):
        ptype = poi_type(tags)
        if not ptype:
            return
        name = tags.get("name", "")
        if ptype in ("peak", "waterfall", "dam") and not name:
            return
        quality = 1.0
        if name:
            quality += 1.0
        if tags.get("wikidata") or tags.get("wikipedia"):
            quality += 2.0
        if tags.get("ele"):
            quality += 0.5
        if ptype in ("tower", "viewpoint", "pass"):
            quality += 0.5
        if quality < MIN_POI_QUALITY:
            return
        ele = parse_ele(tags.get("ele"))
        self.pois[f"{kind}{oid}"] = (ptype, name[:190], lat, lon, ele, quality,
                                     tags.get("wikidata", "").split(";")[0][:20], tags.get("website", ""))


def poi_type(tags) -> str | None:
    if tags.get("man_made") == "tower" and tags.get("tower:type") == "observation":
        return "tower"
    if tags.get("tourism") == "viewpoint":
        return "viewpoint"
    if tags.get("mountain_pass") == "yes":
        return "pass"
    hist = tags.get("historic")
    if hist == "castle":
        return "castle"
    if hist == "ruins":
        return "ruins"
    if tags.get("waterway") == "waterfall" or tags.get("natural") == "waterfall":
        return "waterfall"
    if tags.get("waterway") == "dam":
        return "dam"
    if tags.get("natural") == "peak":
        return "peak"
    amenity = tags.get("amenity")
    if amenity in ("cafe", "restaurant", "pub", "biergarten"):
        if tags.get("motorcycle") in ("yes", "designated") or "moto" in tags.get("name", "").lower():
            return "biker"
    return None


def parse_ele(raw: str | None) -> str:
    if not raw:
        return ""
    try:
        return str(int(round(float(raw.replace(",", ".").split()[0].rstrip("m")))))
    except ValueError:
        return ""


class PlaceIndex:
    """Grid index of settlements for a cheap 'how much of this road is in a town' estimate."""

    CELL = 0.05

    def __init__(self, places):
        self.grid = defaultdict(list)
        for lat, lon, r in places:
            self.grid[(int(lat / self.CELL), int(lon / self.CELL))].append((lat, lon, r))

    def urban(self, lat: float, lon: float) -> bool:
        ci, cj = int(lat / self.CELL), int(lon / self.CELL)
        for di in (-1, 0, 1):
            for dj in (-1, 0, 1):
                for plat, plon, r in self.grid.get((ci + di, cj + dj), ()):
                    if abs(plat - lat) * 111000 < r and haversine(lat, lon, plat, plon) < r:
                        return True
        return False


def build_edges(ways):
    """Split ways at junctions so every edge runs from one intersection to the next."""
    use = defaultdict(int)
    for hw, ref, name, oneway, ids, lats, lons in ways.values():
        for i, nid in enumerate(ids):
            use[nid] += 2 if i in (0, len(ids) - 1) else 1
    for wid, (hw, ref, name, oneway, ids, lats, lons) in ways.items():
        start = 0
        for i in range(1, len(ids)):
            if i == len(ids) - 1 or use[ids[i]] > 2:
                yield {
                    "way": wid, "hw": hw, "ref": ref, "name": name, "oneway": oneway,
                    "a": ids[start], "b": ids[i],
                    "lats": list(lats[start:i + 1]), "lons": list(lons[start:i + 1]),
                }
                start = i


def edge_metrics(e):
    length, weighted = curvature(e["lats"], e["lons"])
    e["len"] = length
    e["curvy"] = weighted
    e["cpk"] = (weighted / length * 1000.0) if length > 0 else 0.0
    k = 1
    e["head_out"] = bearing(e["lats"][-1 - k], e["lons"][-1 - k], e["lats"][-1], e["lons"][-1])
    e["head_in"] = bearing(e["lats"][0], e["lons"][0], e["lats"][k], e["lons"][k])


def urban_share(e, places: PlaceIndex) -> float:
    n = len(e["lats"])
    samples = range(0, n, max(1, n // 8))
    return sum(1 for k in samples if places.urban(e["lats"][k], e["lons"][k])) / len(samples)


def read_extract(path: str, bbox) -> tuple[list, list, dict]:
    """One extract -> (curvy edges, places, POIs). Straight edges can never join a stretch, so they are dropped."""
    cache = path + ".edges.pickle"
    if bbox == WORLD and os.path.exists(cache) and os.path.getmtime(cache) > os.path.getmtime(path):
        with open(cache, "rb") as fh:
            return pickle.load(fh)
    t = time.time()
    c = Collector(bbox)
    c.apply_file(path, locations=True, idx="flex_mem", filters=[osmium.filter.KeyFilter(*TAG_KEYS)])
    roads = len(c.ways)
    edges = []
    for e in build_edges(c.ways):
        edge_metrics(e)
        if e["cpk"] >= MIN_EDGE_CURVY * 0.6:
            edges.append(e)
    result = (edges, c.places, c.pois)
    if bbox == WORLD:
        with open(cache + ".part", "wb") as fh:
            pickle.dump(result, fh, pickle.HIGHEST_PROTOCOL)
        os.replace(cache + ".part", cache)
    print(f"{os.path.basename(path)}: {roads} roads, {len(edges)} curvy edges, {len(c.pois)} POIs ({time.time() - t:.0f} s)", flush=True)
    return result


def good_edge(e) -> bool:
    return e["cpk"] >= MIN_EDGE_CURVY * 0.6 and e["urban"] < 0.6


def chain_stretches(edges):
    """Greedily chain curvy edges into continuous stretches, best edges first."""
    by_node = defaultdict(list)
    for idx, e in enumerate(edges):
        by_node[e["a"]].append((idx, False))
        if not e["oneway"]:
            by_node[e["b"]].append((idx, True))
    used = [False] * len(edges)
    order = sorted(range(len(edges)), key=lambda i: -edges[i]["curvy"])
    stretches = []

    def oriented(idx, rev):
        e = edges[idx]
        if not rev:
            return e["a"], e["b"], e["lats"], e["lons"], e["head_in"], e["head_out"]
        return (e["b"], e["a"], e["lats"][::-1], e["lons"][::-1],
                (e["head_out"] + 180) % 360, (e["head_in"] + 180) % 360)

    def same_road(a, b):
        return bool((a["ref"] and a["ref"] == b["ref"]) or (a["name"] and a["name"] == b["name"]))

    def extend(node, heading, forward, current):
        parts = []
        while True:
            best = None
            for idx, rev in by_node.get(node, ()) if forward else incoming(node):
                if used[idx] or not good_edge(edges[idx]):
                    continue
                a, b, la, lo, hin, hout = oriented(idx, rev)
                t = turn(heading, hin if forward else hout)
                if same_road(current, edges[idx]):
                    t *= 0.3
                if t > MAX_TURN_DEG:
                    continue
                cand = (t - edges[idx]["cpk"] / 20.0, idx, rev)
                if best is None or cand < best:
                    best = cand
            if best is None:
                return parts
            _, idx, rev = best
            used[idx] = True
            a, b, la, lo, hin, hout = oriented(idx, rev)
            parts.append((idx, rev))
            node, heading = (b, hout) if forward else (a, hin)
            current = edges[idx]

    rev_index = defaultdict(list)
    for idx, e in enumerate(edges):
        rev_index[e["b"]].append((idx, False))
        if not e["oneway"]:
            rev_index[e["a"]].append((idx, True))

    def incoming(node):
        return rev_index.get(node, ())

    for idx in order:
        e = edges[idx]
        if used[idx] or e["cpk"] < MIN_EDGE_CURVY or e["urban"] >= 0.5:
            continue
        used[idx] = True
        fwd = extend(e["b"], e["head_out"], True, e)
        back = extend(e["a"], e["head_in"], False, e)
        parts = list(reversed(back)) + [(idx, False)] + fwd
        stretches.append(parts)
    return stretches, oriented


def stretch_record(parts, edges, oriented):
    lats: list[float] = []
    lons: list[float] = []
    length = curvy = urban_len = 0.0
    refs, names, classes, way_ids, oneway = [], [], [], [], False
    for idx, rev in parts:
        _, _, la, lo, _, _ = oriented(idx, rev)
        e = edges[idx]
        if lats:
            la, lo = la[1:], lo[1:]
        lats.extend(la)
        lons.extend(lo)
        length += e["len"]
        curvy += e["curvy"]
        urban_len += e["urban"] * e["len"]
        oneway = oneway or e["oneway"]
        for lst, val in ((refs, e["ref"]), (names, e["name"]), (classes, e["hw"]), (way_ids, str(e["way"]))):
            if val and val not in lst:
                lst.append(val)
    if length < MIN_STRETCH_M:
        return None
    urban = urban_len / length
    cpk = curvy / length * 1000.0
    cls = max((ROAD_CLASSES.get(c, 0.9) for c in classes), default=0.9)
    raw = min(cpk, 600.0) / 600.0
    score = 100.0 * raw ** 0.7 * (1.0 - urban) ** 1.5 * cls * min(1.0, 0.55 + 0.15 * math.log1p(length / 1000.0))
    slats, slons = simplify(lats, lons)
    return {
        "name": names[0][:190] if names else "",
        "ref": refs[0][:40] if refs else "",
        "highway": classes[0] if classes else "",
        "way_ids": " ".join(way_ids[:40]),
        "length_m": int(round(length)),
        "curvature": int(round(curvy)),
        "curvy_per_km": round(cpk, 1),
        "urban_share": round(urban, 3),
        "fun_score": round(max(0.0, min(100.0, score)), 1),
        "oneway": int(oneway),
        "start_lat": round(lats[0], 6), "start_lng": round(lons[0], 6),
        "end_lat": round(lats[-1], 6), "end_lng": round(lons[-1], 6),
        "mid_lat": round(lats[len(lats) // 2], 6), "mid_lng": round(lons[len(lons) // 2], 6),
        "min_lat": round(min(lats), 6), "max_lat": round(max(lats), 6),
        "min_lng": round(min(lons), 6), "max_lng": round(max(lons), 6),
        "geometry": encode_polyline(slats, slons),
    }


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("pbf", nargs="+", help="OSM .pbf (or .osm) extracts")
    ap.add_argument("--out", default="out", help="output directory")
    ap.add_argument("--bbox", help="west,south,east,north (default: whole extracts)")
    ap.add_argument("--jobs", type=int, default=3, help="extracts read at once, up to ~3 GB RAM each")
    args = ap.parse_args()

    bbox = tuple(float(v) for v in args.bbox.split(",")) if args.bbox else WORLD
    os.makedirs(args.out, exist_ok=True)
    edges, all_places, pois = [], [], {}
    owner: dict[int, int] = {}  # neighbouring extracts both contain the ways that cross the border
    with ProcessPoolExecutor(args.jobs) as pool:
        for no, (part, part_places, part_pois) in enumerate(pool.map(read_extract, args.pbf, [bbox] * len(args.pbf))):
            edges += [e for e in part if owner.setdefault(e["way"], no) == no]
            all_places += part_places
            pois.update(part_pois)

    places = PlaceIndex(set(all_places))
    print(f"{len(edges)} curvy edges, chaining …", flush=True)
    for e in edges:
        e["urban"] = urban_share(e, places)
    stretches, oriented = chain_stretches(edges)
    records = [r for r in (stretch_record(p, edges, oriented) for p in stretches) if r]
    records.sort(key=lambda r: -r["fun_score"])
    print(f"{len(records)} fun stretches", flush=True)

    seg_path = os.path.join(args.out, "segments.csv")
    with open(seg_path, "w", newline="", encoding="utf-8") as fh:
        w = csv.DictWriter(fh, fieldnames=list(records[0].keys()) if records else ["name"])
        w.writeheader()
        w.writerows(records)

    poi_path = os.path.join(args.out, "pois.csv")
    with open(poi_path, "w", newline="", encoding="utf-8") as fh:
        w = csv.writer(fh)
        w.writerow(["osm_id", "type", "name", "lat", "lng", "ele", "quality", "wikidata", "website"])
        for oid, (ptype, name, lat, lon, ele, q, wd, web) in pois.items():
            w.writerow([oid, ptype, name, round(lat, 6), round(lon, 6), ele, q, wd, web])

    print(f"wrote {seg_path} and {poi_path}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
