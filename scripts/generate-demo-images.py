from PIL import Image, ImageDraw
import os, random, glob

IMG_OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "custom-assets", "images")
WEBP_PRODUCTS = os.path.join(IMG_OUT, "products-webp")
os.makedirs(IMG_OUT, exist_ok=True)
os.makedirs(WEBP_PRODUCTS, exist_ok=True)

# 1. Create textured hero banner image (oversized uncompressed PNG for Baseline LCP defect, clean WebP for Remediated)
random.seed(42)
W, H = 1600, 720
img = Image.new("RGB", (W, H), (22, 46, 74))
px = img.load()
for y in range(H):
    for x in range(W):
        # Smooth gradient + deterministic weave texture so PNG is genuinely ~300KB+ unoptimized
        r = min(255, max(0, int(18 + (x / W) * 42 + ((x * 7 + y * 13) % 19))))
        g = min(255, max(0, int(44 + (y / H) * 48 + ((x * 11 + y * 5) % 17))))
        b = min(255, max(0, int(76 + (x / W) * 65 + ((x * 3 + y * 17) % 21))))
        px[x, y] = (r, g, b)

draw = ImageDraw.Draw(img)
for gx in range(80, W, 160):
    draw.rectangle([gx, 60, gx + 96, H - 60], outline=(72, 130, 178), width=2)
draw.rectangle([100, 140, W - 100, H - 140], fill=(15, 34, 58), outline=(235, 179, 66), width=4)
draw.text((150, 230), "VEXACRAFT OUTFITTERS - SIMULATED STORE", fill=(248, 250, 252))
draw.text((150, 290), "Apparel, Gear & Indie Audio Showcase Catalog", fill=(203, 213, 225))
draw.text((150, 350), "Offline Local WooCommerce + HPOS Demonstration", fill=(235, 179, 66))

baseline_png = os.path.join(IMG_OUT, "hero-vexacraft-baseline.png")
img.save(baseline_png, format="PNG", compress_level=1)

opt_img = img.resize((1200, 540), Image.Resampling.LANCZOS)
optimized_webp = os.path.join(IMG_OUT, "hero-vexacraft-optimized.webp")
opt_img.save(optimized_webp, format="WEBP", quality=82, method=6)

# 2. Also create compact WebP copies of all cached product images for Post-Fix optimization
src_imgs = sorted(glob.glob(os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "vendor-pins", "product-images", "*")))
converted = 0
for sp in src_imgs:
    base = os.path.splitext(os.path.basename(sp))[0] + ".webp"
    dp = os.path.join(WEBP_PRODUCTS, base)
    with Image.open(sp) as im:
        im.convert("RGB").save(dp, format="WEBP", quality=82, method=6)
        converted += 1

print({
    "baselinePngKB": round(os.path.getsize(baseline_png) / 1024, 1),
    "optimizedWebpKB": round(os.path.getsize(optimized_webp) / 1024, 1),
    "productWebpCount": converted,
})
