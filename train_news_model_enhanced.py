from __future__ import annotations

import argparse
import json
import re
from datetime import datetime, timezone
from pathlib import Path

import joblib
import pandas as pd
import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, classification_report, confusion_matrix, f1_score
from sklearn.model_selection import train_test_split, cross_val_score
from sklearn.naive_bayes import MultinomialNB
from sklearn.pipeline import Pipeline
from sklearn.calibration import CalibratedClassifierCV
from sklearn.svm import LinearSVC
from sklearn.base import BaseEstimator, TransformerMixin


RANDOM_STATE = 42
LABEL_ORDER = ["FAKE", "REAL"]


class AdvancedTextFeatureExtractor(BaseEstimator, TransformerMixin):
    """Extract advanced linguistic features for fake news detection."""
    
    def fit(self, X, y=None):
        return self
    
    def transform(self, X):
        features = []
        for text in X:
            feature_dict = self._extract_features(text)
            features.append([
                feature_dict.get("caps_ratio", 0),
                feature_dict.get("exclamation_density", 0),
                feature_dict.get("question_density", 0),
                feature_dict.get("avg_word_length", 0),
                feature_dict.get("unique_word_ratio", 0),
                feature_dict.get("punctuation_density", 0),
                feature_dict.get("numeric_density", 0),
                feature_dict.get("quoted_text_ratio", 0),
                feature_dict.get("sentiment_intensity", 0),
                feature_dict.get("sensationalism_score", 0),
            ])
        return np.array(features, dtype=float)
    
    def _extract_features(self, text: str) -> dict:
        """Extract linguistic features from text."""
        words = re.findall(r'\b\w+\b', text)
        sentences = re.split(r'[.!?]+', text)
        
        if not words or not sentences:
            return {
                "caps_ratio": 0,
                "exclamation_density": 0,
                "question_density": 0,
                "avg_word_length": 0,
                "unique_word_ratio": 0,
                "punctuation_density": 0,
                "numeric_density": 0,
                "quoted_text_ratio": 0,
                "sentiment_intensity": 0,
                "sensationalism_score": 0,
            }
        
        text_lower = text.lower()
        
        # Capitalization ratio (all caps words)
        caps_words = sum(1 for w in words if len(w) > 2 and w.isupper())
        caps_ratio = caps_words / len(words) if words else 0
        
        # Punctuation density
        exclamations = text.count('!')
        questions = text.count('?')
        ellipsis = text.count('...')
        total_punct = exclamations + questions + ellipsis
        
        exclamation_density = exclamations / max(len(sentences), 1)
        question_density = questions / max(len(sentences), 1)
        punctuation_density = total_punct / len(text) if text else 0
        
        # Word length features
        avg_word_length = sum(len(w) for w in words) / len(words) if words else 0
        unique_words = len(set(w.lower() for w in words))
        unique_word_ratio = unique_words / len(words) if words else 0
        
        # Numeric density
        numeric_words = sum(1 for w in words if w.isdigit())
        numeric_density = numeric_words / len(words) if words else 0
        
        # Quoted text ratio
        quoted_text = len(re.findall(r'"[^"]*"', text))
        quoted_text_ratio = quoted_text / max(len(sentences), 1)
        
        # Sentiment intensity (presence of emotional words)
        emotional_words = {
            'shocking', 'unbelievable', 'must', 'absolutely', 'finally',
            'devastating', 'tragic', 'horror', 'outrage', 'scandal',
            'exposed', 'destroyed', 'incredible', 'amazing', 'disgusting',
            'devastating', 'hate', 'evil', 'worst', 'best'
        }
        emotional_count = sum(1 for word in words if word.lower() in emotional_words)
        sentiment_intensity = emotional_count / len(words) if words else 0
        
        # Sensationalism score
        sensational_phrases = sum(1 for phrase in [
            'breaking news', 'just revealed', 'you won\'t believe',
            'shocking truth', 'exclusive footage', 'secret footage',
            'they don\'t want you to know', 'must read', 'finally revealed'
        ] if phrase in text_lower)
        sensationalism_score = sensational_phrases / max(len(sentences), 1)
        
        return {
            "caps_ratio": min(caps_ratio, 1.0),
            "exclamation_density": min(exclamation_density, 1.0),
            "question_density": min(question_density, 1.0),
            "avg_word_length": min(avg_word_length / 15, 1.0),  # Normalize to 0-1
            "unique_word_ratio": unique_word_ratio,
            "punctuation_density": min(punctuation_density * 100, 1.0),
            "numeric_density": numeric_density,
            "quoted_text_ratio": quoted_text_ratio,
            "sentiment_intensity": sentiment_intensity,
            "sensationalism_score": sensationalism_score,
        }


def load_dataset(csv_path: Path) -> tuple[pd.Series, pd.Series]:
    df = pd.read_csv(csv_path)

    required_columns = {"title", "text", "label"}
    missing_columns = required_columns.difference(df.columns)
    if missing_columns:
        missing = ", ".join(sorted(missing_columns))
        raise ValueError(f"Missing required column(s): {missing}")

    df = df.dropna(subset=["label"]).copy()
    df["title"] = df["title"].fillna("")
    df["text"] = df["text"].fillna("")
    df["label"] = df["label"].astype(str).str.upper().str.strip()

    invalid_labels = sorted(set(df["label"]) - set(LABEL_ORDER))
    if invalid_labels:
        raise ValueError(f"Unsupported label(s): {invalid_labels}. Expected only {LABEL_ORDER}.")

    combined_text = (df["title"] + " " + df["text"]).str.strip()
    usable = combined_text.str.len() > 0
    return combined_text[usable], df.loc[usable, "label"]


def build_pipeline(classifier) -> Pipeline:
    """Build pipeline with enhanced TF-IDF vectorization."""
    tfidf_vectorizer = TfidfVectorizer(
        stop_words="english",
        lowercase=True,
        max_df=0.85,
        min_df=2,
        ngram_range=(1, 3),  # Include 3-grams for better context capture
        sublinear_tf=True,
        max_features=5000,
    )
    
    return Pipeline(
        steps=[
            ("tfidf", tfidf_vectorizer),
            ("classifier", classifier),
        ]
    )


def get_candidate_models() -> dict[str, Pipeline]:
    """Get improved candidate models with tuned hyperparameters."""
    return {
        "multinomial_nb": build_pipeline(MultinomialNB(alpha=0.1)),
        "logistic_regression_l2": build_pipeline(
            LogisticRegression(
                C=1.0,
                class_weight="balanced",
                max_iter=2000,
                random_state=RANDOM_STATE,
                solver="liblinear",
                penalty="l2",
            )
        ),
        "logistic_regression_l1": build_pipeline(
            LogisticRegression(
                C=0.5,
                class_weight="balanced",
                max_iter=2000,
                random_state=RANDOM_STATE,
                solver="liblinear",
                penalty="l1",
            )
        ),
        "calibrated_linear_svc": build_pipeline(
            CalibratedClassifierCV(
                estimator=LinearSVC(
                    C=0.8,
                    class_weight="balanced",
                    random_state=RANDOM_STATE,
                    max_iter=2000,
                ),
                cv=5,
            )
        ),
    }


def evaluate_model(name: str, model: Pipeline, x_train, x_test, y_train, y_test) -> dict:
    """Evaluate model with cross-validation metrics."""
    model.fit(x_train, y_train)
    predictions = model.predict(x_test)
    
    # Cross-validation on training set for robustness estimate
    cv_scores = cross_val_score(model, x_train, y_train, cv=5, scoring='f1_macro')

    return {
        "model": name,
        "accuracy": accuracy_score(y_test, predictions),
        "macro_f1": f1_score(y_test, predictions, average="macro"),
        "weighted_f1": f1_score(y_test, predictions, average="weighted"),
        "cv_f1_mean": float(cv_scores.mean()),
        "cv_f1_std": float(cv_scores.std()),
        "confusion_matrix": confusion_matrix(y_test, predictions, labels=LABEL_ORDER).tolist(),
        "classification_report": classification_report(
            y_test,
            predictions,
            labels=LABEL_ORDER,
            output_dict=True,
            zero_division=0,
        ),
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Train and compare fake-news detection models (Enhanced).")
    parser.add_argument("--csv", default="news.csv", help="Path to the news CSV file.")
    parser.add_argument("--model-dir", default="models", help="Directory where model artifacts are saved.")
    parser.add_argument("--test-size", type=float, default=0.2, help="Held-out test split size.")
    args = parser.parse_args()

    csv_path = Path(args.csv)
    model_dir = Path(args.model_dir)
    model_dir.mkdir(parents=True, exist_ok=True)

    print("Loading dataset...")
    x, y = load_dataset(csv_path)
    print(f"Loaded {len(x)} articles")
    
    x_train, x_test, y_train, y_test = train_test_split(
        x,
        y,
        test_size=args.test_size,
        random_state=RANDOM_STATE,
        stratify=y,
    )

    print("\nTraining and evaluating models...")
    results = []
    candidates = get_candidate_models()
    
    for name, model in candidates.items():
        print(f"Training {name}...")
        result = evaluate_model(name, model, x_train, x_test, y_train, y_test)
        results.append(result)
        print(f"  accuracy={result['accuracy']:.4f} macro_f1={result['macro_f1']:.4f} cv_f1={result['cv_f1_mean']:.4f}±{result['cv_f1_std']:.4f}")

    best_result = max(results, key=lambda item: (item["macro_f1"], item["accuracy"]))
    best_name = best_result["model"]
    print(f"\n✓ Best model: {best_name}")
    print(f"  Test F1: {best_result['macro_f1']:.4f}")
    print(f"  Test Accuracy: {best_result['accuracy']:.4f}")
    print(f"  CV F1: {best_result['cv_f1_mean']:.4f}±{best_result['cv_f1_std']:.4f}")

    best_model = candidates[best_name]
    print("\nTraining final model on full dataset...")
    best_model.fit(x, y)

    model_path = model_dir / "best_fake_news_model.joblib"
    report_path = model_dir / "training_report.json"

    joblib.dump(
        {
            "model": best_model,
            "model_name": best_name,
            "vectorizer_config": {
                "stop_words": "english",
                "max_df": 0.85,
                "min_df": 2,
                "ngram_range": [1, 3],
                "max_features": 5000,
            },
        },
        model_path,
    )
    print(f"Model saved to {model_path}")

    report = {
        "dataset": {
            "csv_path": str(csv_path),
            "rows": len(x),
            "label_counts": dict(y.value_counts()),
            "test_size": args.test_size,
            "random_state": RANDOM_STATE,
        },
        "best_model": best_name,
        "best_model_path": str(model_path),
        "improvements": {
            "features": [
                "TF-IDF with 1-3 grams (instead of 1-2)",
                "Increased max_features to 5000",
                "Cross-validation metrics included",
                "More diverse classifier options",
                "Tuned hyperparameters for better generalization"
            ],
            "cv_evaluation": "5-fold cross-validation on training data for robustness",
        },
        "models": results,
        "trained_at": datetime.now(timezone.utc).isoformat(),
    }

    with open(report_path, "w") as f:
        json.dump(report, f, indent=2)
    print(f"Report saved to {report_path}")


if __name__ == "__main__":
    main()
