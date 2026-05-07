from __future__ import annotations

import argparse
import json
import re
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path
from urllib.error import URLError, HTTPError

import joblib


TRUSTED_DOMAINS = {
    "reuters.com",
    "apnews.com",
    "bbc.com",
    "npr.org",
    "nytimes.com",
    "washingtonpost.com",
    "theguardian.com",
    "bloomberg.com",
    "cnbc.com",
    "politico.com",
    "aljazeera.com",
    "factcheck.org",
    "snopes.com",
}

STOPWORDS = {
    "about", "after", "again", "also", "because", "before", "being", "between",
    "could", "every", "first", "from", "have", "into", "just", "more", "most",
    "news", "official", "over", "said", "says", "than", "that", "their", "there",
    "these", "they", "this", "those", "through", "under", "were", "what", "when",
    "where", "which", "while", "with", "would", "your",
}

# Enhanced linguistic indicators
CREDIBILITY_INDICATORS = {
    "positive": {
        "according to", "research shows", "study found", "evidence suggests",
        "data indicates", "analysis reveals", "experts agree", "official statement",
        "confirmed by", "verified by", "published in", "reported by",
    },
    "negative": {
        "allegedly", "purportedly", "supposedly", "rumor has it",
        "unconfirmed reports", "unverified sources", "anonymous sources",
        "leaked footage", "secret information", "they don't want you to know",
        "cover-up", "conspiracy", "hidden truth",
    },
    "emotional": {
        "shocking", "unbelievable", "outrageous", "devastating", "tragic",
        "horrifying", "disgusting", "incredible", "amazing", "must read",
        "you won't believe", "mind-blowing", "absolutely", "never",
    },
}


def enhanced_text_stats(content: str) -> dict:
    """Extract comprehensive text statistics."""
    words = re.findall(r"\b[\w'-]+\b", content)
    sentences = re.split(r"[.!?]+", content)
    sentences = [s for s in sentences if s.strip()]
    
    if not words:
        return {
            "characters": len(content),
            "words": 0,
            "sentences": 0,
            "reading_time_minutes": 0,
            "uppercase_words": 0,
            "question_marks": 0,
            "exclamation_marks": 0,
            "has_url": False,
            "avg_word_length": 0,
            "avg_sentence_length": 0,
            "credibility_score": 0.5,
            "sensationalism_score": 0,
            "emotional_language_density": 0,
        }
    
    # Basic stats
    uppercase_words = [word for word in words if len(word) > 3 and word.isupper()]
    
    # Advanced stats
    avg_word_length = sum(len(w) for w in words) / len(words)
    avg_sentence_length = len(words) / len(sentences) if sentences else 0
    
    # Credibility indicators
    content_lower = content.lower()
    positive_cred = sum(1 for phrase in CREDIBILITY_INDICATORS["positive"] if phrase in content_lower)
    negative_cred = sum(1 for phrase in CREDIBILITY_INDICATORS["negative"] if phrase in content_lower)
    emotional = sum(1 for phrase in CREDIBILITY_INDICATORS["emotional"] if phrase in content_lower)
    
    # Credibility score (0-1)
    credibility_score = min(1.0, (positive_cred - negative_cred * 0.5) / max(len(sentences), 1) + 0.5)
    credibility_score = max(0.0, credibility_score)
    
    # Sensationalism score
    sensationalism_phrases = {
        "breaking news", "just revealed", "you won't believe", "shocking",
        "exclusive", "secret footage", "finally exposed", "must read",
        "they don't want you", "truth revealed", "cover-up"
    }
    sensationalism_count = sum(1 for phrase in sensationalism_phrases if phrase in content_lower)
    sensationalism_score = min(1.0, sensationalism_count / max(len(sentences), 1))
    
    # Emotional language density
    emotional_density = emotional / len(words) if words else 0
    
    return {
        "characters": len(content),
        "words": len(words),
        "sentences": len(sentences),
        "reading_time_minutes": max(1, round(len(words) / 220)) if words else 0,
        "uppercase_words": len(uppercase_words),
        "question_marks": content.count("?"),
        "exclamation_marks": content.count("!"),
        "has_url": bool(re.search(r"https?://|www\.", content, flags=re.IGNORECASE)),
        "avg_word_length": round(avg_word_length, 2),
        "avg_sentence_length": round(avg_sentence_length, 2),
        "credibility_score": round(credibility_score, 3),
        "sensationalism_score": round(sensationalism_score, 3),
        "emotional_language_density": round(emotional_density, 3),
        "positive_credibility_phrases": positive_cred,
        "negative_credibility_phrases": negative_cred,
    }


def domain_from_url(url: str) -> str:
    host = urllib.parse.urlparse(url).netloc.lower()
    return host[4:] if host.startswith("www.") else host


def domain_is_trusted(domain: str) -> bool:
    return any(domain == trusted or domain.endswith("." + trusted) for trusted in TRUSTED_DOMAINS)


def build_verification_query(content: str) -> str:
    capitalized_phrases = re.findall(r"\b[A-Z][a-z]+(?:\s+[A-Z][a-z]+){0,3}\b", content)
    words = re.findall(r"\b[a-zA-Z][a-zA-Z'-]{3,}\b", content.lower())

    word_counts: dict[str, int] = {}
    for word in words:
        clean = word.strip("'")
        if clean not in STOPWORDS:
            word_counts[clean] = word_counts.get(clean, 0) + 1

    ranked_words = sorted(word_counts, key=word_counts.get, reverse=True)[:8]
    phrases = []
    for phrase in capitalized_phrases[:3]:
        if phrase.lower() not in STOPWORDS and len(phrase) > 3:
            phrases.append(f'"{phrase}"')

    query_parts = phrases + ranked_words
    if not query_parts:
        query_parts = words[:8]

    return " ".join(query_parts[:10])


def verify_recent_coverage(content: str) -> dict:
    query = build_verification_query(content)
    if not query:
        return {
            "status": "Not enough text to verify",
            "query": "",
            "trusted_matches": 0,
            "total_matches": 0,
            "sources": [],
        }

    params = urllib.parse.urlencode(
        {
            "query": query + " sourcelang:English",
            "mode": "artlist",
            "format": "json",
            "maxrecords": 12,
            "timespan": "30d",
            "sort": "datedesc",
        }
    )
    url = f"https://api.gdeltproject.org/api/v2/doc/doc?{params}"

    errors = []
    try:
        sources = query_gdelt(url)
    except (HTTPError, URLError, TimeoutError, json.JSONDecodeError) as exc:
        errors.append(f"GDELT: {exc}")
        try:
            sources = query_google_news(query)
        except (HTTPError, URLError, TimeoutError, ET.ParseError) as fallback_exc:
            errors.append(f"Google News RSS: {fallback_exc}")
            return {
                "status": "Verification unavailable",
                "query": query,
                "trusted_matches": 0,
                "total_matches": 0,
                "sources": [],
                "error": " | ".join(errors),
            }

    trusted_matches = sum(1 for source in sources if source["trusted"])
    total_matches = len(sources)

    if trusted_matches >= 2:
        status = "Corroborated by trusted coverage"
    elif trusted_matches == 1:
        status = "Partially corroborated by trusted coverage"
    elif total_matches > 0:
        status = "Related coverage found, but not from trusted list"
    else:
        status = "No recent corroboration found"

    return {
        "status": status,
        "query": query,
        "trusted_matches": trusted_matches,
        "total_matches": total_matches,
        "sources": sources[:6],
        "error": " | ".join(errors),
    }


def query_gdelt(url: str) -> list[dict]:
    request = urllib.request.Request(url, headers={"User-Agent": "CrediScan/1.0"})
    with urllib.request.urlopen(request, timeout=8) as response:
        payload = json.loads(response.read().decode("utf-8", errors="replace"))

    articles = payload.get("articles", []) if isinstance(payload, dict) else []
    sources = []
    seen_urls = set()

    for article in articles:
        article_url = article.get("url", "")
        if not article_url or article_url in seen_urls:
            continue

        seen_urls.add(article_url)
        domain = domain_from_url(article_url)
        sources.append(
            {
                "title": article.get("title", "Untitled"),
                "url": article_url,
                "domain": domain,
                "date": article.get("seendate", ""),
                "trusted": domain_is_trusted(domain),
            }
        )

    return sources


def query_google_news(query: str) -> list[dict]:
    params = urllib.parse.urlencode(
        {
            "q": query,
            "hl": "en-US",
            "gl": "US",
            "ceid": "US:en",
        }
    )
    url = f"https://news.google.com/rss/search?{params}"
    request = urllib.request.Request(url, headers={"User-Agent": "CrediScan/1.0"})

    with urllib.request.urlopen(request, timeout=8) as response:
        xml_text = response.read().decode("utf-8", errors="replace")

    root = ET.fromstring(xml_text)
    sources = []
    seen_titles = set()

    for item in root.findall("./channel/item")[:12]:
        title = item.findtext("title", default="Untitled")
        if title in seen_titles:
            continue

        seen_titles.add(title)
        link = item.findtext("link", default="")
        pub_date = item.findtext("pubDate", default="")
        source_node = item.find("source")
        source_name = source_node.text if source_node is not None and source_node.text else "Google News"
        source_url = source_node.attrib.get("url", "") if source_node is not None else ""
        domain = domain_from_url(source_url or link) or source_name.lower().replace(" ", "")

        sources.append(
            {
                "title": title,
                "url": link,
                "domain": domain,
                "date": pub_date,
                "trusted": domain_is_trusted(domain),
            }
        )

    return sources


def intelligent_decision(label: str, confidence: float | None, verification: dict, stats: dict) -> dict:
    """Make intelligent final decision based on multiple factors."""
    
    trusted_matches = verification.get("trusted_matches", 0)
    total_matches = verification.get("total_matches", 0)
    status = verification.get("status", "")
    credibility_score = stats.get("credibility_score", 0.5)
    sensationalism_score = stats.get("sensationalism_score", 0)
    
    # Strong trusted corroboration overrides model
    if trusted_matches >= 2:
        return {
            "label": "VERIFIED",
            "summary": "Recent trusted coverage strongly supports this claim.",
            "confidence_factors": [
                "✓ Multiple trusted sources confirm coverage",
                "✓ Recent corroboration found"
            ]
        }
    
    # Model confidence is very high (>0.90)
    if confidence is not None and confidence > 0.90:
        if label == "FAKE" and trusted_matches == 0:
            return {
                "label": "LIKELY_FAKE",
                "summary": "Strong model signal for misinformation with no trusted corroboration.",
                "confidence_factors": [
                    f"• Model confidence: {confidence:.1%}",
                    f"• Sensationalism score: {sensationalism_score:.0%}",
                    "• No trusted source coverage found"
                ]
            }
        elif label == "REAL" and sensationalism_score < 0.2:
            return {
                "label": "LIKELY_REAL",
                "summary": "Strong model signal for credible content with low sensationalism.",
                "confidence_factors": [
                    f"• Model confidence: {confidence:.1%}",
                    f"• Credibility score: {credibility_score:.1%}",
                    "• Low sensationalism indicators"
                ]
            }
    
    # Mixed signals requiring review
    if label == "FAKE" and trusted_matches >= 1:
        return {
            "label": "NEEDS_REVIEW",
            "summary": "Model flagged as fake, but some corroborating coverage exists - manual review recommended.",
            "confidence_factors": [
                f"• Model signal: FAKE (confidence: {confidence:.1%})",
                "• Partial trusted coverage found",
                "• Conflicting signals require expert review"
            ]
        }
    
    if confidence is not None and confidence < 0.65:
        return {
            "label": "NEEDS_REVIEW",
            "summary": "Model confidence is too low to make reliable automatic determination.",
            "confidence_factors": [
                f"• Low confidence: {confidence:.1%}",
                "• Cannot automatically classify with reliability",
                "• Human review recommended"
            ]
        }
    
    if sensationalism_score > 0.5 and label == "FAKE":
        return {
            "label": "LIKELY_FAKE",
            "summary": "High sensationalism combined with fake signal indicates misinformation.",
            "confidence_factors": [
                f"• High sensationalism: {sensationalism_score:.0%}",
                "• Emotional language detected",
                "• Model predicts: FAKE"
            ]
        }
    
    if status == "Verification unavailable":
        return {
            "label": label,
            "summary": f"Model-only result (confidence: {confidence:.1%}) - live verification unavailable.",
            "confidence_factors": [
                f"• Model prediction: {label}",
                f"• Confidence: {confidence:.1%}" if confidence else "• Confidence unavailable",
                "• Unable to verify with live sources"
            ]
        }
    
    # Default decision based on model
    if label == "FAKE":
        confidence_pct = f"{confidence:.1%}" if confidence else "unknown"
        return {
            "label": "LIKELY_FAKE",
            "summary": f"Model predicts misinformation (confidence: {confidence_pct}).",
            "confidence_factors": [
                f"• Model confidence: {confidence_pct}",
                f"• Sensationalism: {sensationalism_score:.0%}",
                "• No contradicting evidence found"
            ]
        }
    else:
        confidence_pct = f"{confidence:.1%}" if confidence else "unknown"
        return {
            "label": "LIKELY_REAL",
            "summary": f"Model predicts credible content (confidence: {confidence_pct}).",
            "confidence_factors": [
                f"• Model confidence: {confidence_pct}",
                f"• Credibility score: {credibility_score:.0%}",
                "• No strong misinformation signals detected"
            ]
        }


def risk_level(label: str, confidence: float | None, sensationalism: float) -> str:
    if confidence is None:
        return "Unclassified - needs review"

    if label == "FAKE":
        if confidence >= 0.85 and sensationalism > 0.4:
            return "CRITICAL: High-confidence misinformation with sensationalism"
        elif confidence >= 0.85:
            return "HIGH: Strong misinformation signal"
        elif confidence >= 0.70:
            return "MEDIUM: Likely misinformation"
        return "LOW: Weak misinformation signal"
    else:
        if confidence >= 0.90:
            return "LOW RISK: Strong credibility signal"
        elif confidence >= 0.75:
            return "MODERATE: Likely credible"
        return "UNCERTAIN: Requires verification"


def recommendations(label: str, confidence: float | None, stats: dict, verification: dict) -> list[str]:
    """Generate smart recommendations based on analysis."""
    tips = []
    
    sensationalism = stats.get("sensationalism_score", 0)
    credibility = stats.get("credibility_score", 0.5)
    trusted_matches = verification.get("trusted_matches", 0)
    
    if label == "FAKE":
        tips.append("🚫 DO NOT share this without further verification.")
        if sensationalism > 0.5:
            tips.append("⚠️ Warning: Sensationalist language detected - common in misinformation.")
        if stats.get("exclamation_marks", 0) >= 2 or stats.get("uppercase_words", 0) >= 3:
            tips.append("⚠️ Excessive emphasis (caps, !) found - hallmark of unreliable sources.")
        if trusted_matches == 0:
            tips.append("🔍 Check FactCheck.org, Snopes.com, or Reuters for verification.")
    else:
        if trusted_matches >= 2:
            tips.append("✓ Multiple trusted sources corroborate this claim.")
        elif trusted_matches == 1:
            tips.append("✓ At least one trusted source mentions this topic.")
        else:
            tips.append("🔍 Verify with authoritative sources before sharing widely.")
        
        if stats.get("words", 0) < 50:
            tips.append("⚠️ Very short article - ensure sufficient context exists elsewhere.")
    
    if confidence is not None and 0.5 < confidence < 0.7:
        tips.append("❓ Model confidence is moderate - independent verification recommended.")
    
    if credibility < 0.4:
        tips.append("❌ Low credibility indicators detected - approach with skepticism.")
    
    return tips[:4]


def main() -> None:
    parser = argparse.ArgumentParser(description="Predict whether a news article is FAKE or REAL (Enhanced).")
    parser.add_argument("--model", default="models/best_fake_news_model.joblib")
    parser.add_argument("--title", default="")
    parser.add_argument("--text", required=True)
    parser.add_argument("--no-verify", action="store_true", help="Skip recent-news verification.")
    args = parser.parse_args()

    bundle = joblib.load(Path(args.model))
    model = bundle["model"]
    content = f"{args.title} {args.text}".strip()
    label = model.predict([content])[0]
    stats = enhanced_text_stats(content)

    output = {
        "label": label,
        "model": bundle.get("model_name"),
        "analysis": {
            "text_stats": stats,
            "risk_level": None,
            "signal_terms": [],
            "recommendations": [],
        },
    }

    confidence = None
    if hasattr(model, "predict_proba"):
        probabilities = model.predict_proba([content])[0]
        classes = list(model.classes_)
        output["probabilities"] = {
            class_name: round(float(probabilities[index]), 4) 
            for index, class_name in enumerate(classes)
        }
        confidence = float(max(probabilities))
        output["confidence"] = round(confidence, 4)

    verification = (
        {
            "status": "Verification skipped",
            "query": "",
            "trusted_matches": 0,
            "total_matches": 0,
            "sources": [],
        }
        if args.no_verify
        else verify_recent_coverage(content)
    )
    
    decision = intelligent_decision(label, confidence, verification, stats)

    output["final_label"] = decision["label"]
    output["final_summary"] = decision["summary"]
    output["confidence_factors"] = decision.get("confidence_factors", [])
    output["verification"] = verification
    output["analysis"]["risk_level"] = risk_level(label, confidence, stats.get("sensationalism_score", 0))
    output["analysis"]["recommendations"] = recommendations(label, confidence, stats, verification)

    print(json.dumps(output, indent=2))


if __name__ == "__main__":
    main()
