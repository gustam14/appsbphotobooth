using SkiaSharp;

namespace SBPhotobooth.Core;

/// <summary>Makes the web copy of a capture: the original stays on the booth PC
/// (hosting disk is limited); the gallery gets a max-1600px JPEG at q82, which
/// keeps a 24MP DSLR frame around a few hundred KB.</summary>
public static class WebCopy
{
    public static byte[] Make(byte[] imageBytes, int maxDimension = 1600, int quality = 82)
    {
        using var src = SKBitmap.Decode(imageBytes) ?? throw new InvalidOperationException("not an image");
        var scale = Math.Min(1.0, (double)maxDimension / Math.Max(src.Width, src.Height));
        if (scale >= 1.0 && imageBytes.Length < 1_500_000) return imageBytes; // already web-sized
        var w = Math.Max(1, (int)Math.Round(src.Width * scale));
        var h = Math.Max(1, (int)Math.Round(src.Height * scale));
        using var dst = src.Resize(new SKImageInfo(w, h), SKFilterQuality.High) ?? throw new InvalidOperationException("resize failed");
        using var img = SKImage.FromBitmap(dst);
        using var data = img.Encode(SKEncodedImageFormat.Jpeg, quality);
        return data.ToArray();
    }
}
