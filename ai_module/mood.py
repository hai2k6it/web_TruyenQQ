import hashlib
import json
import math
import os
import re
import sys
import tempfile
import unicodedata
from collections import Counter
from pathlib import Path

if os.name == "posix":
    import fcntl

KEYWORDS_FILE = Path(__file__).resolve().parents[1] / "includes" / "discovery_keywords.json"
KEYWORDS_SOURCE = KEYWORDS_FILE.read_bytes()


# Query synonyms and catalog evidence are separate so a broad tag does not imply a specific trope.
THEMES = {
    "growth": ("Nhân vật từ yếu lên mạnh", "tu yeu len manh|yeu len manh|tu yeu den manh|tang cap|level up|progression fantasy|truong thanh qua chien dau", "tu yeu len manh|yeu nhat tro thanh|tang cap|thang cap|level up|progression fantasy|weak to strong"),
    "system": ("Hệ thống và sinh tồn", "he thong|sinh ton|system apocalypse|survival game", "he thong|sinh ton|system apocalypse|survival game"),
    "power": ("Nhân vật chính áp đảo", "ba dao|main manh|main op|overpowered|vo doi|nhan vat chinh rat manh", "ba dao|overpowered|vo doi|manh nhat|bat ky quai vat nao chi bang mot dam|one punch man"),
    "secret": ("Giấu thân phận hoặc sức mạnh", "giau nghe|giau suc manh|giau than phan|than phan bi mat|hidden power|secret identity", "giau nghe|giau suc manh|giau than phan|than phan bi mat|hidden power|secret identity"),
    "gentle": ("Nhẹ nhàng, chữa lành", "nhe nhang|chua lanh|binh yen|thu gian|cozy|comfort read|feel good|doc buoi toi|thu thai", "nhe nhang|chua lanh|binh yen|thu gian|cozy|comfort read|feel good|heartwarming|wholesome|slice of life|daily life|country life|doi thuong|gentle humor"),
    "study": (
        "Phương pháp và kỹ năng học tập",
        "hoc tap|viec hoc|tu hoc|ky nang hoc|phuong phap hoc|cach hoc|hoc hieu qua|on thi|luyen thi|ky thuat ghi nho|study skills|study techniques|how to study|learning strategies",
        "hoc tap|ky nang hoc|phuong phap hoc|cach hoc|hoc hieu qua|on thi|luyen thi|ky thuat ghi nho|study skills|study techniques|how to study|learning strategies|learning how to learn|exam preparation",
    ),
    "school": ("Học đường", "hoc duong|tuoi hoc tro|hoc tro|truong hoc|hoc sinh|school|ban cung lop", "hoc duong|tuoi hoc tro|hoc tro|truong hoc|high school|middle school|boarding school|schoolgirl|school students|schools in fiction|truong cap ba"),
    "comedy": ("Hài hước", "hai huoc|vui nhon|giai tri|de cuoi|comedy|funny|humor", "hai huoc|vui nhon|comedy|funny|humor|humour|humorous|satire"),
    "supernatural": ("Siêu nhiên", "sieu nhien|paranormal|supernatural|phep thuat|phu thuy|ma quai|tam linh", "sieu nhien|paranormal|supernatural|phep thuat|phu thuy|magic|witch|witches|psychic|vampire|ghost|ma quai|tam linh"),
    "drama": ("Drama hoặc bi kịch", "drama|bi kich|nguoc tam|nguoc|tragic|tragedy", "drama|bi kich|nguoc tam|tragic|tragedy|terminally ill|heartbreak|domestic abuse|terminal illness"),
    "horror": ("Kinh dị", "kinh di|truyen ma|horror|rung ron", "kinh di|horror|rung ron|macabre"),
    "romance": ("Tình cảm", "tinh cam|tinh yeu|lang man|romance|ngon tinh", "tinh cam|tinh yeu|lang man|romance|ngon tinh|love stories"),
    "action": ("Hành động", "hanh dong|danh nhau|vo thuat|action|fighting", "hanh dong|vo thuat|action|fighting|martial arts"),
    "mystery": ("Trinh thám", "trinh tham|pha an|tham tu|detective|mystery", "trinh tham|pha an|tham tu|detective|mystery"),
}

STOP_WORDS = set("toi minh ban muon tim goi y cho sach truyen cuon quyen bo tap vol volume nao co mot ve doc thi cung kieu nhu voi va hoac nhung nhan vat chinh main rat the loai hay noi dung yeu to de khong chi duoc la cua the and the with this that from for book novel fiction story published thong tin lan dau nam xuat ban chu de".split())
for key, profile in json.loads(KEYWORDS_SOURCE).items():
    THEMES[key] = (profile["label"], profile["query"], profile["evidence"])

FICTION_THEME_CATEGORIES = {"truyen-kinh-di": "horror", "truyen-hai-huoc": "comedy", "truyen-lang-man": "romance"}
NONFICTION_CATEGORIES = {"sach-cntt", "sach-kinh-doanh", "sach-phat-trien-ban-than"}
STUDY_SUBJECT_LABELS = {
    "sach-phat-trien-ban-than": "Giáo trình tâm lý học",
    "sach-cntt": "Sách nhập môn lập trình và công nghệ",
    "sach-kinh-doanh": "Giáo trình kinh doanh và quản trị",
}
STUDY_TITLE_CLUE = re.compile(r"\b(?:giao trinh|sach giao khoa|nhap mon|tu co ban|for beginners|introduction to|educational psychology|textbook)\b")
STUDY_TAG_CLUE = re.compile(r"\b(?:giao trinh|sach giao khoa|textbooks?|educational psychology)\b")
NEGATION = r"\b(?:khong(?:\s+(?:muon|thich|can|co|bi|qua|doc|nen))*|tranh|no|without|it)\s+"


def normalise(value):
    text = unicodedata.normalize("NFKD", str(value or "").lower().replace("đ", "d"))
    return " ".join(re.findall(r"[^\W_]+", "".join(char for char in text if not unicodedata.combining(char))))


def pattern(terms):
    return r"(?:" + "|".join(re.escape(term) for term in sorted(terms.split("|"), key=len, reverse=True)) + r")(?:s|es)?\b"


QUERY_PATTERNS = {key: pattern(theme[1]) for key, theme in THEMES.items()}
CATALOG_PATTERNS = {key: re.compile(r"\b" + pattern(theme[2])) for key, theme in THEMES.items()}
THEME_PHRASE = r"(?:truyen |sach |yeu to |the loai )?(?:" + "|".join(QUERY_PATTERNS.values()) + ")"
EXCLUSION_PATTERN = re.compile(NEGATION + THEME_PHRASE + r"(?: (?:va|hay|hoac) " + THEME_PHRASE + r")*")


def tokens(text):
    words = [word for word in text.split() if len(word) >= 2 and not word.isdecimal() and word not in STOP_WORDS]
    return Counter(words + [f"{left} {right}" for left, right in zip(words, words[1:])])


def vector(counts, idf):
    weights = {term: (1 + math.log(count)) * idf[term] for term, count in counts.items() if term in idf}
    norm = math.sqrt(sum(weight * weight for weight in weights.values()))
    return {term: weight / norm for term, weight in weights.items()} if norm else {}


def cosine(left, right):
    return sum(weight * right.get(term, 0) for term, weight in left.items())


def build_index(documents):
    index = {}
    frequencies = Counter()
    for product_id, title, tags, description, category in documents:
        title = normalise(title)
        tags = normalise(tags)
        description = normalise(description)
        # Imported youth labels may describe the catalog grouping without establishing a school setting.
        evidence_tags = re.sub(r"^(?:teen school romance thanh xuan hoc duong|young adult romance tuoi hoc tro tinh cam)\b", "", tags)
        combined = f"{title} {evidence_tags} {description}"
        # Study guides need explicit evidence in a title or tag, not a passing mention in a plot.
        themes = [key for key, regex in CATALOG_PATTERNS.items() if regex.search(f"{title} {evidence_tags}" if key == "study" else combined)]
        category_theme = FICTION_THEME_CATEGORIES.get(category)
        if category_theme and category_theme not in themes:
            themes.append(category_theme)
        counts = tokens(f"{title} {tags} {description}") + tokens(tags) + tokens(title)
        counts.update({f"theme:{theme}": 5 for theme in themes})
        frequencies.update(counts.keys())
        index[str(product_id)] = {"counts": counts, "themes": themes}

    idf = {term: math.log((len(documents) + 1) / (count + 1)) + 1 for term, count in frequencies.items()}
    for row in index.values():
        row["vector"] = vector(row.pop("counts"), idf)
    return {"idf": idf, "products": index}


def catalog_documents(catalog):
    return [
        (int(book["product_id"]), book["title"], book["tags"], book["description"], book["slug"])
        for book in sorted(catalog, key=lambda item: int(item["product_id"]))
    ]


def read_index(path, digest):
    try:
        cached = json.loads(path.read_text(encoding="utf-8"))
        if cached["digest"] == digest:
            return cached["index"]
    except (OSError, ValueError, KeyError, TypeError):
        pass
    return None


def write_index(path, digest, index):
    temporary = None
    try:
        with tempfile.NamedTemporaryFile("w", encoding="utf-8", dir=path.parent, delete=False) as handle:
            temporary = Path(handle.name)
            json.dump({"digest": digest, "index": index}, handle, ensure_ascii=False, separators=(",", ":"))
        os.replace(temporary, path)
    finally:
        if temporary:
            temporary.unlink(missing_ok=True)


def load_index(documents, cache_file=None, seed_file=None):
    payload = json.dumps(documents, ensure_ascii=False).encode()
    digest = hashlib.sha256(Path(__file__).read_bytes() + KEYWORDS_SOURCE + payload).hexdigest()
    for path in (cache_file, seed_file):
        cached = read_index(path, digest) if path else None
        if cached is not None:
            return cached
    if cache_file is None:
        return build_index(documents)

    try:
        with cache_file.with_suffix(".lock").open("a") as lock:
            if os.name == "posix":
                fcntl.flock(lock, fcntl.LOCK_EX)
            cached = read_index(cache_file, digest)
            if cached is not None:
                return cached
            index = build_index(documents)
            try:
                write_index(cache_file, digest, index)
            except OSError:
                pass
            return index
    except OSError:
        return build_index(documents)


def seed_index(snapshot_path, index_path):
    snapshot = json.loads(snapshot_path.read_text(encoding="utf-8"))
    slugs = {category["category_id"]: category["slug"] for category in snapshot["categories"]}
    products = [dict(product, slug=slugs[product["category_id"]]) for product in snapshot["products"]]
    load_index(catalog_documents(products), cache_file=index_path)
    index_path.chmod(0o644)


def find_reference(query, catalog):
    marker = re.search(r"\b(?:giong(?: nhu)?|tuong tu|kieu nhu|like|similar to) ", query)
    if not marker:
        return None, query
    suffix = query[marker.end():]
    candidates = []
    for product in catalog:
        parts = re.split(r"\s+[-–—]\s+|\(|\)|,?\s+(?:tập|vol\.?|volume)\s+\d+", product["title"], flags=re.I)
        for title in parts:
            alias = normalise(title)
            if len(alias) >= 5 and (suffix == alias or suffix.startswith(alias + " ")):
                candidates.append((len(alias), product, alias))
    if not candidates:
        return None, query
    _, product, alias = max(candidates, key=lambda item: (item[0], int(item[1]["stock"]) > 0))
    return product, (query[:marker.start()] + suffix[len(alias):]).strip()


def study_alternatives(query, catalog):
    # Exam and memorisation requests need matching materials rather than general textbooks.
    if re.search(r"\b(?:on thi|luyen thi|ky thuat ghi nho)\b", query):
        return []
    subject_text = re.sub(r"\b" + QUERY_PATTERNS["study"], " ", query)
    subject_words = set(subject_text.split()) - STOP_WORDS - {"cac", "nhieu", "ho", "tro", "giup", "them", "tot", "hon", "sinh", "vien", "chung", "mon"}
    matches = []
    for book in catalog:
        category = book["slug"]
        if category not in STUDY_SUBJECT_LABELS or int(book["stock"]) <= 0:
            continue
        title = normalise(book["title"])
        tags = normalise(book["tags"])
        title_clue = STUDY_TITLE_CLUE.search(title)
        tag_clue = STUDY_TAG_CLUE.search(tags)
        if not (title_clue or tag_clue) or not subject_words <= set((title + " " + tags).split()):
            continue
        score = 2 * bool(title_clue) + bool(tag_clue)
        if re.search(r"\b(?:giao trinh|nhap mon|tu co ban)\b", title):
            score += 1
        matches.append((score, title, category, book))

    matches.sort(key=lambda item: (item[0], int(item[3]["stock"])), reverse=True)
    selected = []
    seen = set()
    for _, title, category, book in matches:
        group = title if subject_words else category
        if group in seen:
            continue
        seen.add(group)
        selected.append({"product_id": int(book["product_id"]), "reasons": [STUDY_SUBJECT_LABELS[category]], "shared_context": []})
        if len(selected) == 5:
            break
    if not subject_words:
        labels = list(STUDY_SUBJECT_LABELS.values())
        selected.sort(key=lambda match: labels.index(match["reasons"][0]))
    return selected


def rank(query, catalog, cache_file=None, seed_file=None):
    query = normalise(query)
    reference, query = find_reference(query, catalog)
    exclusions = EXCLUSION_PATTERN.findall(query)
    excluded = set()
    for phrase in exclusions:
        excluded.update(theme for theme, terms in QUERY_PATTERNS.items() if re.search(r"\b" + terms, phrase))
    query = EXCLUSION_PATTERN.sub(" ", query)

    wanted = {theme for theme, terms in QUERY_PATTERNS.items() if re.search(r"\b" + terms, query)} - excluded
    counts = tokens(query)
    counts.update({f"theme:{theme}": 5 for theme in wanted})
    result = {
        "requested": [THEMES[theme][0] for theme in THEMES if theme in wanted],
        "excluded": [THEMES[theme][0] for theme in THEMES if theme in excluded],
        "study_search": "study" in wanted,
        "reference_id": None,
        "matches": [],
    }
    if reference:
        result["reference_id"] = int(reference["product_id"])
    if not counts and not reference:
        return result

    # Price and stock are read live, while the text vectors only change with the catalog text.
    index = load_index(catalog_documents(catalog), cache_file, seed_file)
    query_vector = vector(counts, index["idf"])
    reference_data = index["products"].get(str(result["reference_id"]))
    candidates = []
    lighter_options = []
    lighter_themes = {"gentle", "comedy"} - excluded
    allow_lighter_options = wanted == {"uplifting"} and not reference
    for product in catalog:
        product_id = int(product["product_id"])
        if int(product["stock"]) <= 0 or product_id == result["reference_id"]:
            continue
        row = index["products"][str(product_id)]
        themes = set(row["themes"])
        if result["study_search"] and "study" not in themes:
            continue
        if not result["study_search"] and product["slug"] in NONFICTION_CATEGORIES:
            continue
        if themes & excluded or (wanted & {"uplifting", "gentle", "comedy"} and "horror" in themes and "horror" not in wanted):
            continue
        if "school" in wanted and "school" not in themes:
            continue
        if {"school", "supernatural"} <= wanted and "supernatural" not in themes:
            continue
        matched = wanted & themes
        lighter_match = themes & lighter_themes
        has_heavier_theme = themes & {"drama", "action", "mystery"}
        if allow_lighter_options and not matched and lighter_match and not has_heavier_theme:
            lighter_options.append((
                2 * ("gentle" in lighter_match) + ("comedy" in lighter_match),
                int(product["stock"]),
                {"product_id": product_id, "reasons": [THEMES[key][0] for key in THEMES if key in lighter_match], "shared_context": []},
            ))
        similarity = cosine(query_vector, row["vector"])
        reference_score = cosine(reference_data["vector"], row["vector"]) if reference_data else 0
        if wanted and not matched and reference_score < 0.24:
            continue
        if len(wanted) >= 3 and len(matched) < 2 and not reference_data:
            continue
        if not wanted and similarity < 0.14 and reference_score < 0.18:
            continue
        score = similarity + 1.4 * reference_score + 0.16 * len(matched)
        context_themes = themes.intersection(reference_data["themes"]) if reference_data else set()
        match = {
            "product_id": product_id,
            "reasons": [THEMES[theme][0] for theme in THEMES if theme in matched][:3],
            "shared_context": [THEMES[theme][0] for theme in THEMES if theme in context_themes - matched][:2],
        }
        candidates.append((len(matched) == len(wanted), score, int(product["stock"]), match))

    candidates.sort(key=lambda item: item[:3], reverse=True)
    result["matches"] = [item[3] for item in candidates[:5]]
    result["partial"] = bool(wanted) and not any(item[0] for item in candidates)
    if not result["matches"] and lighter_options:
        lighter_options.sort(key=lambda item: item[:2], reverse=True)
        result["matches"] = [item[2] for item in lighter_options[:5]]
        result["mood_alternatives"] = True
    if wanted == {"study"} and not result["matches"] and not reference and not excluded:
        result["matches"] = study_alternatives(query, catalog)
        result["study_alternatives"] = bool(result["matches"])
    return result


if __name__ == "__main__":
    if sys.argv[1:2] == ["--seed"]:
        seed_index(Path(sys.argv[2]), Path(sys.argv[3]))
    else:
        request = json.load(sys.stdin.buffer)
        cache = Path(sys.argv[1]) if len(sys.argv) > 1 else None
        seed_path = os.getenv("SMART_BOOKSTORE_MOOD_SEED")
        print(json.dumps(rank(request["query"], request["catalog"], cache, Path(seed_path) if seed_path else None)))
