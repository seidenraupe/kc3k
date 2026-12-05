"""Register the four Mokuso frames to one shared crop.

Keypoints are taken from the upper hall (windows, walls), so the people can
change pose without shifting the camera frame.
"""

from pathlib import Path

import cv2
import numpy as np

ROOT = Path(__file__).resolve().parents[1]
SRC = ROOT / "Fotos neu"
OUT = ROOT / "public" / "media" / "home"
NAMES = ["moxo 01.jpg", "moxo 02.jpg", "moxo 03.jpg", "moxo 04.jpg"]
OUT_WIDTH = 2400


def load(name: str) -> np.ndarray:
    image = cv2.imread(str(SRC / name))
    if image is None:
        raise SystemExit(f"missing {name}")
    return image


def homography_to_ref(ref: np.ndarray, image: np.ndarray) -> np.ndarray:
    def prep(img: np.ndarray):
        gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
        scale = 1400 / gray.shape[1]
        small = cv2.resize(gray, (int(gray.shape[1] * scale), int(gray.shape[0] * scale)))
        mask = np.zeros(small.shape, np.uint8)
        mask[: int(small.shape[0] * 0.58), :] = 255
        orb = cv2.ORB_create(nfeatures=5000)
        points, desc = orb.detectAndCompute(small, mask)
        return points, desc, scale

    kp1, des1, s1 = prep(ref)
    kp2, des2, s2 = prep(image)
    matches = cv2.BFMatcher(cv2.NORM_HAMMING).knnMatch(des2, des1, k=2)
    good = [m for m, n in matches if m.distance < 0.72 * n.distance]
    if len(good) < 12:
        raise SystemExit(f"too few matches: {len(good)}")
    src = np.float32([kp2[m.queryIdx].pt for m in good]) / s2
    dst = np.float32([kp1[m.trainIdx].pt for m in good]) / s1
    matrix, inliers = cv2.findHomography(src, dst, cv2.RANSAC, 3.0)
    if matrix is None:
        raise SystemExit("homography failed")
    print(f"matches {len(good)} inliers {int(inliers.sum())}")
    return matrix


def main() -> None:
    frames = [load(name) for name in NAMES]
    ref = frames[0]
    height, width = ref.shape[:2]
    aligned = [ref]
    masks = [np.full((height, width), 255, np.uint8)]
    for image in frames[1:]:
        matrix = homography_to_ref(ref, image)
        aligned.append(cv2.warpPerspective(image, matrix, (width, height)))
        masks.append(
            cv2.warpPerspective(np.full(image.shape[:2], 255, np.uint8), matrix, (width, height))
        )

    overlap = np.ones((height, width), np.uint8) * 255
    for mask in masks:
        overlap = cv2.bitwise_and(overlap, mask)
    ys, xs = np.where(overlap > 0)
    x0, x1 = int(xs.min()), int(xs.max())
    y0, y1 = int(ys.min()), int(ys.max())
    # Drop a thin border where interpolation softens the edge.
    pad = 8
    x0, y0 = x0 + pad, y0 + pad
    x1, y1 = x1 - pad, y1 - pad
    print(f"crop {x0},{y0} {x1 - x0}x{y1 - y0}")

    OUT.mkdir(parents=True, exist_ok=True)
    for index, frame in enumerate(aligned, start=1):
        crop = frame[y0:y1, x0:x1]
        out_h = round(crop.shape[0] * OUT_WIDTH / crop.shape[1])
        resized = cv2.resize(crop, (OUT_WIDTH, out_h), interpolation=cv2.INTER_AREA)
        target = OUT / f"moxo-0{index}.jpg"
        cv2.imwrite(str(target), resized, [int(cv2.IMWRITE_JPEG_QUALITY), 82])
        print(f"{target.name} {resized.shape[1]}x{resized.shape[0]}")


if __name__ == "__main__":
    main()
