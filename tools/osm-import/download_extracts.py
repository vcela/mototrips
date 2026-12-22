#!/usr/bin/env python3
"""Download the Geofabrik OSM extracts for all covered countries into ./data.

Usage: python download_extracts.py [--only czech-republic] [--refresh]
"""

import argparse
import os
import sys
import urllib.request
from concurrent.futures import ThreadPoolExecutor

BASE = "https://download.geofabrik.de/europe/"
EXTRACTS = {
    "czech-republic": "czech-republic-latest.osm.pbf",
    "slovakia": "slovakia-latest.osm.pbf",
    "austria": "austria-latest.osm.pbf",
    "sachsen": "germany/sachsen-latest.osm.pbf",
    "oberfranken": "germany/bayern/oberfranken-latest.osm.pbf",
    "oberpfalz": "germany/bayern/oberpfalz-latest.osm.pbf",
    "niederbayern": "germany/bayern/niederbayern-latest.osm.pbf",
    "dolnoslaskie": "poland/dolnoslaskie-latest.osm.pbf",
    "opolskie": "poland/opolskie-latest.osm.pbf",
    "slaskie": "poland/slaskie-latest.osm.pbf",
    "malopolskie": "poland/malopolskie-latest.osm.pbf",
    "podkarpackie": "poland/podkarpackie-latest.osm.pbf",
    "oberbayern": "germany/bayern/oberbayern-latest.osm.pbf",
    "schwaben": "germany/bayern/schwaben-latest.osm.pbf",
    "mittelfranken": "germany/bayern/mittelfranken-latest.osm.pbf",
    "unterfranken": "germany/bayern/unterfranken-latest.osm.pbf",
    "freiburg": "germany/baden-wuerttemberg/freiburg-regbez-latest.osm.pbf",
    "karlsruhe": "germany/baden-wuerttemberg/karlsruhe-regbez-latest.osm.pbf",
    "stuttgart": "germany/baden-wuerttemberg/stuttgart-regbez-latest.osm.pbf",
    "tuebingen": "germany/baden-wuerttemberg/tuebingen-regbez-latest.osm.pbf",
    "slovenia": "slovenia-latest.osm.pbf",
    "italy-nord-est": "italy/nord-est-latest.osm.pbf",
    "italy-nord-ovest": "italy/nord-ovest-latest.osm.pbf",
    "switzerland": "switzerland-latest.osm.pbf",
    "croatia": "croatia-latest.osm.pbf",
    "romania": "romania-latest.osm.pbf",
    "rhone-alpes": "france/rhone-alpes-latest.osm.pbf",
    "provence-alpes-cote-d-azur": "france/provence-alpes-cote-d-azur-latest.osm.pbf",
}


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--only", nargs="*", help="subset of: " + ", ".join(EXTRACTS))
    ap.add_argument("--refresh", action="store_true", help="download again even if the file exists")
    ap.add_argument("--dir", default="data")
    args = ap.parse_args()
    os.makedirs(args.dir, exist_ok=True)

    def fetch(item):
        key, path = item
        target = os.path.join(args.dir, os.path.basename(path))
        if os.path.exists(target) and not args.refresh:
            print(f"{key}: already there", flush=True)
            return
        urllib.request.urlretrieve(BASE + path, target + ".part")
        os.replace(target + ".part", target)
        print(f"{key}: {target} ({os.path.getsize(target) / 1e6:.0f} MB)", flush=True)

    wanted = [i for i in EXTRACTS.items() if not args.only or i[0] in args.only]
    with ThreadPoolExecutor(2) as pool:  # Geofabrik asks for few parallel downloads
        list(pool.map(fetch, wanted))
    return 0


if __name__ == "__main__":
    sys.exit(main())
