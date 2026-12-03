import json
import os
import sys

from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity


def connect_database():
    import pyodbc

    server = os.getenv("SMART_BOOKSTORE_DB_SERVER", "DESKTOP-NC78VN5")
    database = os.getenv("SMART_BOOKSTORE_DB_NAME", "smart_bookstore")
    username = os.getenv("SMART_BOOKSTORE_DB_USER", "")
    password = os.getenv("SMART_BOOKSTORE_DB_PASSWORD", "")
    driver = os.getenv("SMART_BOOKSTORE_ODBC_DRIVER", "ODBC Driver 18 for SQL Server")
    if username:
        connection_string = f"DRIVER={{{driver}}};SERVER={server};DATABASE={database};UID={username};PWD={password};TrustServerCertificate=yes"
    else:
        connection_string = f"DRIVER={{{driver}}};SERVER={server};DATABASE={database};Trusted_Connection=yes;TrustServerCertificate=yes"
    return pyodbc.connect(connection_string, timeout=5)


def read_catalog():
    with connect_database() as connection:
        cursor = connection.cursor()
        cursor.execute("SELECT product_id, category_id, title, author, description, tags, price, stock FROM products WHERE status = 'active'")
        fields = [field[0] for field in cursor.description]
        return [dict(zip(fields, row)) for row in cursor.fetchall()]


def recommend(product_id, limit=6, products=None):
    products = read_catalog() if products is None else products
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
