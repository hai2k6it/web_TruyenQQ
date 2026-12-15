import json
import sys

from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity


def recommend(product_id, limit=6, products=None):
    if products is None:
        raise ValueError("Catalog data must be passed on standard input using --stdin.")
    target = next((item for item in products if int(item["product_id"]) == product_id), None)
    if target is None:
        return []

    documents = []
    for item in products:
        tags = str(item["tags"] or "")
        title = str(item["title"] or "")
        author = str(item["author"] or "")
        description = str(item["description"] or "")
        documents.append(f"{tags} {tags} {tags} {title} {author} {description}")

    matrix = TfidfVectorizer(token_pattern=r"(?u)\b\w+\b", strip_accents="unicode").fit_transform(documents)
    target_index = products.index(target)
    similarities = cosine_similarity(matrix[target_index], matrix).ravel()
    target_price = float(target["price"] or 0)
    candidates = []
    for index, item in enumerate(products):
        if int(item["product_id"]) == product_id or int(item["stock"] or 0) <= 0:
            continue
        if similarities[index] < 0.025:
            continue
        price = float(item["price"] or 0)
        price_similarity = 1.0 - min(abs(price - target_price) / max(target_price, price, 1.0), 1.0)
        category_bonus = 0.05 if item["category_id"] == target["category_id"] else 0.0
        score = float(similarities[index]) * 0.85 + price_similarity * 0.10 + category_bonus
        candidates.append((score, int(item["product_id"])))

    candidates.sort(key=lambda pair: pair[0], reverse=True)
    return [{"product_id": product_id, "score": round(score, 6)} for score, product_id in candidates[:limit]]


if __name__ == "__main__":
    try:
        requested_id = int(sys.argv[1])
        products = json.load(sys.stdin.buffer) if "--stdin" in sys.argv[2:] else None
        print(json.dumps(recommend(requested_id, products=products)))
    except Exception as error:
        print(f"Recommendation failed: {error}", file=sys.stderr)
        sys.exit(1)
