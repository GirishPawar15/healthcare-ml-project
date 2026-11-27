#!/usr/bin/env python3
"""
MedCore Health - CLI Inference Tool for Medical Cancer Risk Assessment
Direct Python CLI interface invoked by PHP (/opt/venv/bin/python)
Loads models relative to this script directory (os.path.dirname(__file__))
"""

import argparse
import json
import os
import sys
from pathlib import Path

# Set TF logging level
os.environ.setdefault("TF_CPP_MIN_LOG_LEVEL", "2")

# Ensure script directory is on sys.path
SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
if SCRIPT_DIR not in sys.path:
    sys.path.insert(0, SCRIPT_DIR)

try:
    import app as ai_app
except ImportError as exc:
    print(json.dumps({"success": False, "message": f"Failed to import AI application module: {exc}"}))
    sys.exit(1)


def main():
    parser = argparse.ArgumentParser(description="MedCore Health ML CLI Inference")
    parser.add_argument("--scan", required=True, help="Path to medical scan image")
    parser.add_argument("--scan-type", default="MRI", help="Scan type (MRI, CT-Scan, X-Ray)")
    parser.add_argument("--cancer-type", default="Auto-Detect", help="Cancer focus or Auto-Detect")
    parser.add_argument("--bp", type=float, default=120.0, help="Systolic blood pressure")
    parser.add_argument("--glucose", type=float, default=100.0, help="Blood glucose (mg/dL)")
    parser.add_argument("--smoking", type=float, default=0.0, help="Smoking pack-years")
    parser.add_argument("--cea", type=float, default=0.0, help="CEA tumor marker (ng/mL)")
    parser.add_argument("--ca125", type=float, default=0.0, help="CA-125 marker (U/mL)")
    args = parser.parse_args()

    scan_path = os.path.abspath(args.scan)
    if not os.path.isfile(scan_path):
        print(json.dumps({"success": False, "message": f"Scan file not found: {scan_path}"}))
        sys.exit(1)

    try:
        with open(scan_path, "rb") as f:
            raw_bytes = f.read()
    except Exception as exc:
        print(json.dumps({"success": False, "message": f"Failed to read scan file: {exc}"}))
        sys.exit(1)

    # Ensure model is loaded
    if ai_app.model is None:
        ai_app.load_trained_model()

    if ai_app.model is None:
        print(json.dumps({
            "success": False,
            "message": f"Trained model not available: {ai_app.model_load_error}"
        }))
        sys.exit(1)

    try:
        tensor = ai_app.preprocess_medical_image(raw_bytes)
        with ai_app._predict_lock:
            preds = ai_app.model.predict(tensor, verbose=0)

        probs = preds[0]
        class_names = ai_app.class_names
        top_indices = probs.argsort()[::-1]

        top_predictions = []
        for idx in top_indices[:5]:
            c_name = class_names[idx]
            meta = ai_app.CLASS_METADATA.get(c_name, {
                "cancer_type": "Unknown",
                "label": c_name,
                "is_benign": False
            })
            top_predictions.append({
                "class_name": c_name,
                "cancer_type": meta["cancer_type"],
                "label": meta["label"],
                "is_benign": meta["is_benign"],
                "probability": round(float(probs[idx]), 4),
            })

        chosen_idx = int(top_indices[0])
        chosen_class = class_names[chosen_idx]
        chosen_meta = ai_app.CLASS_METADATA.get(chosen_class, {
            "cancer_type": "Multi-Cancer Assessment",
            "label": chosen_class,
            "is_benign": False
        })

        clinical_risk = ai_app.calculate_clinical_risk({
            "bp": args.bp,
            "glucose": args.glucose,
            "smoking": args.smoking,
            "tumor_marker_cea": args.cea,
            "tumor_marker_ca125": args.ca125,
        })

        actions = ai_app.generate_clinical_actions(
            chosen_meta["cancer_type"],
            chosen_meta["label"],
            chosen_meta["is_benign"],
            clinical_risk
        )

        response_data = {
            "success": True,
            "data": {
                "cancer_type": chosen_meta["cancer_type"],
                "condition": chosen_meta["label"],
                "classification_status": "Benign / Normal Morphology" if chosen_meta["is_benign"] else "Malignant / Suspicious Lesion",
                "is_benign": chosen_meta["is_benign"],
                "confidence": round(float(probs[chosen_idx]) * 100, 2),
                "top_predictions": top_predictions,
                "risk_score": clinical_risk,
                "actions": actions,
                "model_version": "MobileNetV2-MultiCancer-v2.0",
                "input_scan_type": args.scan_type,
            }
        }
        print(json.dumps(response_data))
        sys.exit(0)

    except Exception as exc:
        print(json.dumps({"success": False, "message": f"Inference error: {exc}"}))
        sys.exit(1)


if __name__ == "__main__":
    main()
