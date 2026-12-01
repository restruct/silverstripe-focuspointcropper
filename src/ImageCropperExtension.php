<?php

namespace Restruct\SilverStripe\ImageCropper;

use JonoM\FocusPoint\FieldType\DBFocusPoint;
use SilverStripe\Assets\Image;
use SilverStripe\Assets\Image_Backend;
use SilverStripe\Assets\Storage\AssetContainer;
use SilverStripe\Assets\Storage\DBFile;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
// Was SilverStripe\ORM\DataExtension: deprecated in Silverstripe 5.3 and removed in 6, where
// loading this class fataled the whole application on the next flush. Core\Extension carries
// $db and the other config statics on both majors.
//use SilverStripe\ORM\DataExtension;

/**
 * ImageCropper extension
 * Regular ->Fit() etc methods come from trait ImageManipulation which is applied on Image::class from its parent File::class
 *
 * @extends Extension<Image>
 * @property DBFile|Image $owner
 */
class ImageCropperExtension
    extends Extension
{
    /**
     * Field to hold cropdata
     */
    private static $db = [
        'CropData' => 'Varchar(255)', //stores json
    ];

    /**
     * @Config
     * These options are fed directly to the js cropper (options: https://github.com/fengyuanchen/cropper/blob/v2.3.0/README.md#options)
     */
    private static $cropconfig = array(
        # Optional settings a project may switch on in its own cropconfig (fixed ratio, no initial crop box)
        //'aspectRatio' => 1,
//        'autoCrop' => false,
        'autoCropArea' => 1,
        'movable' => false,
        'rotatable' => false,
        'scalable' => false,
        'zoomable' => false,
    );

    public function onBeforeWrite()
    {
        // @TODO: check if we still need this:
//        if (Config::inst()->get(get_parent_class(), 'flush_on_change') && $this->owner->isChanged('CropData')) {
//            $this->owner->deleteFormattedImages();
//        }
        // Core\Extension has no onBeforeWrite() to call (DataExtension had an empty one), so the
        // parent call is gone; this hook is a no-op until the @TODO above is resolved.
    }

    /**
     * Apply the crop to this image (if any) and just return the cropped image.
     * Use in templates with $CroppedImage
     *
     * Use {@see CroppedFocusFillMax} to prevent upscaling
     *
     * @param int $width Width to crop to
     * @param int $height Height to crop to
     *
     * @return AssetContainer
     */
    public function CroppedImage()
    {
        return $this->applyCropManipulation();
    }
    

    //
    // Special version: CroppedOffsetFill - crop and transpose xPos/yPos offset a certain amount (persentage) (eg move it a bit to the left)
    // @TODO: implement for vertical offset
    // @TODO: check if we need to re-activate the focuspoint-offset functionality (and if this implementation works correctly)
    //
    public function CroppedOffsetFocusFill(int $width, int $height, int $offsetHorizontal = 0, int $offsetVertical = 0)
    {
        // OFFSET CROPDATA (by adding to the left AND/OR (remaining offset) subtract from the right
        $cropData = json_decode( $this->owner->CropData );
        if(!$cropData){
            $cropData = (object) [
                'originalX' => 0,
                'originalY' => 0,
                'originalWidth' => $this->owner->getWidth(),
                'originalHeight' => $this->owner->getHeight(),
            ];
        }
        if(abs($offsetHorizontal)) {
            // offset crop
//            $newOriginalX = $cropData->originalX + $offsetHorizontal;
//            $cropData->originalX = ($offsetHorizontal < 0 ? max(0, $newOriginalX) : min($width, $newOriginalX));
            $cropData->originalX += $offsetHorizontal;
            // subtract any negative margin from the right side instead
            if($cropData->originalX < 0){
                $cropData->originalWidth += $cropData->originalX;
                $cropData->originalX = 0;
            }
            // if offsetLeft+width = wider than image, crop overage from left side instead (add to offsetLeft)
            if($cropData->originalX + $cropData->originalWidth > $this->owner->getWidth()){
                $overage = $cropData->originalX + $cropData->originalWidth - $this->owner->getWidth();
                $cropData->originalX += $overage;
                $cropData->originalWidth -= $overage;
            }
        }
        if(abs($offsetVertical)) {
//            // offset crop
//            $newOriginalY = $cropData->originalY + $offsetVertical;
//            $cropData->originalY = ($offsetVertical < 0 ? max(0, $newOriginalY) : min($height, $newOriginalY));
            user_error('CroppedOffsetFocusFill not yet implemented for Vertical offset...');
        }
        $this->owner->CropData = json_encode($cropData);


//        // OFFSET CROP POSITION
//        // FocusX: Decimal number between -1 & 1, where -1 is far left, 0 is center, 1 is far right.
//        // FocusY: Decimal number between -1 & 1, where -1 is top, 0 is center, 1 is bottom.
//        // offset focuspoint X
//        if(abs($offsetHorizontal)){
//            // eg image cropped to 200x100px with focuspoint at center: 100px,50px (0,0)
//            // offset by -50px horizontally: 50px,50px (relative: 2 / 200px * -50px = -0.5 -> -0.5,0)
//            $addSubtractRelativeOffset = 2 / $width * $offsetHorizontal;
//            // add/substract
//            $newFocusPointX = $this->owner->FocusPointX + $addSubtractRelativeOffset;
//            // assign (while remaining between -1 & +1)
//            $this->owner->FocusPointX = ($newFocusPointX > 0 ? min(1, $newFocusPointX) : max(-1, $newFocusPointX));
//        }
//        // offset focuspoint Y
//        if(abs($offsetVertical)){
//            $addSubtractRelativeOffset = 2 / $height * $offsetVertical;
//            $newFocusPointY = $this->owner->FocusPointY + $addSubtractRelativeOffset;
//            $this->owner->FocusPointY = ($newFocusPointY > 0 ? min(1, $newFocusPointY) : max(-1, $newFocusPointY));
//        }

        return $this->applyCropManipulation()->FocusFill($width, $height);
    }


    //
    // 'GENERAL' image functions, cropper-flavoured
    //

    //ScaleMaxWidth(150)
    public function CroppedScaleWidth(int $width)
    {
        return $this->applyCropManipulation()->ScaleWidth($width);
    }

    //ScaleMaxWidth(150)
    public function CroppedScaleMaxWidth(int $width)
    {
        return $this->applyCropManipulation()->ScaleMaxWidth($width);
    }

    //ScaleHeight(150)
    public function CroppedScaleHeight(int $height)
    {
        return $this->applyCropManipulation()->ScaleHeight($height);
    }

    //ScaleMaxHeight(150)
    public function CroppedScaleMaxHeight(int $height)
    {
        return $this->applyCropManipulation()->ScaleMaxHeight($height);
    }

    //Fit(300,300)
    public function CroppedFit(int $width, int $height)
    {
        return $this->applyCropManipulation()->Fit($width, $height);
    }

    //FitMax(300,300)
    public function CroppedFitMax(int $width, int $height)
    {
        return $this->applyCropManipulation()->FitMax($width, $height);
    }

    //ResizedImage(200, 300)
    public function CroppedResizedImage(int $width, int $height)
    {
        return $this->applyCropManipulation()->ResizedImage($width, $height);
    }

    //Fill(150,150)
    public function CroppedFill(int $width, int $height)
    {
        return $this->applyCropManipulation()->Fill($width, $height);
    }

    //FillMax(150,150)
    public function CroppedFillMax(int $width, int $height)
    {
        return $this->applyCropManipulation()->FillMax($width, $height);
    }

    //CropWidth(150)
    public function CroppedCropWidth(int $width)
    {
        return $this->applyCropManipulation()->CropWidth($width);
    }

    //CropHeight(50)
    public function CroppedCropHeight(int $height)
    {
        return $this->applyCropManipulation()->CropHeight($height);
    }

    //Pad(100, 100, CCCCCC)
    public function CroppedPad(int $width, int $height, $backgroundColor = 'FFFFFF', $transparencyPercent = 0)
    {
        return $this->applyCropManipulation()->Pad($width, $height, $backgroundColor, $transparencyPercent);
    }


    //
    // 'FOCUS' image functions, cropper-flavoured
    //

    //FocusFill(int $width, int $height)
    public function CroppedFocusFill(int $width, int $height)
    {
        return $this->applyCropManipulation($width, $height)->FocusFill($width, $height);
    }

    //FocusFillMax(int $width, int $height)
    public function CroppedFocusFillMax(int $width, int $height)
    {
        return $this->applyCropManipulation($width, $height)->FocusFillMax($width, $height);
    }

    //FocusCropWidth(int $width)
    public function CroppedFocusCropWidth(int $width)
    {
        return $this->applyCropManipulation($width)->FocusCropWidth($width);
    }

    //FocusCropHeight(int $height)
    public function CroppedFocusCropHeight(int $height)
    {
        return $this->applyCropManipulation($height)->FocusCropHeight($height);
    }


    //
    // (LEGACY) ALIASES
    //

    public function CroppedFocusedImage($width, $height)
    {
        return $this->CroppedFocusFill($width, $height);
    }

    public function CroppedImageOnly($width, $height)
    {
        return $this->CroppedFill($width, $height);
    }


    //
    // BASE CROPPER METHOD
    //

    /**
     * Resize and crop image to fill specified dimensions, WHILE first applying the manual cropper selection
     * Use in templates with $CroppedImage
     *
     * @param int $width Width to crop to
     * @param int $height Height to crop to
     * @return AssetContainer
     */
    private function applyCropManipulation(?int $width=null, ?int $height=null, bool $upscale=true)
    {
        // Check if this is an SVG with cropping support
        if ($this->owner->hasMethod('applyCropData') && $this->owner->CropData) {
            $croppedSVG = $this->owner->applyCropData($this->owner->CropData);
            if ($croppedSVG) {
//                return $croppedSVG;
                # The cropped SVG needs the focus point moved into its frame too, exactly as the
                # raster variant below (#11). Without it the variant kept a copy of the original's
                # focus point without a size, and svg-images' Focus* methods fell back to a centre
                # Fill or returned the region uncropped. applyCropData() has validated the JSON.
                $this->withCroppedFocusPoint($croppedSVG, json_decode($this->owner->CropData));

                return $croppedSVG;
            }
            // Fall through to return owner if applyCropData returns null
        }

        $cropData = $this->owner->CropData ? json_decode($this->owner->CropData) : null;

        if (
            $cropData // If we have data and the properties we need are defined
            && property_exists($cropData, 'originalX') && property_exists($cropData, 'originalY')
            && property_exists($cropData, 'originalWidth') && property_exists($cropData, 'originalHeight')
            // AND at least width or height is different from original
            && ($cropData->originalWidth != $this->owner->getWidth() || $cropData->originalHeight != $this->owner->getHeight())
        ) {
            $variantName = $this->owner->variantName('cropped', $cropData->originalX, $cropData->originalY, $cropData->originalWidth, $cropData->originalHeight);
            $newImage = $this->owner->manipulateImage($variantName, function (Image_Backend $backend) use ($cropData) {
                // Silverstripe 6 types these as int and adds a REQUIRED $position to the
                // Image_Backend::crop() interface (core's InterventionBackend defaults it to
                // 'top-left'). Passing it explicitly keeps any other backend working on 6; on 5 the
                // interface takes four arguments and PHP ignores the extra ones. The coordinates
                // are cast because CropData is JSON and a non-integer value would raise a
                // float-to-int deprecation on 6.
//                return $backend->crop($cropData->originalY, $cropData->originalX, $cropData->originalWidth, $cropData->originalHeight);
                return $backend->crop(
                    (int) round($cropData->originalY),
                    (int) round($cropData->originalX),
                    (int) round($cropData->originalWidth),
                    (int) round($cropData->originalHeight),
                    'top-left'
                );
            });

            // If manipulation failed (e.g., SVG images can't be cropped with GD/ImageMagick),
            // fall back to the original image so chained methods can still work
            if (!$newImage) {
                return $this->owner;
            }

            # The focus point recalculation lives in withCroppedFocusPoint(), shared with the SVG
            # path above (#11)
            $this->withCroppedFocusPoint($newImage, $cropData);

            return $newImage;
        }

        // Else just return the full image(?)
        return $this->owner;
    }

    /**
     * Give a cropped variant the owner's focus point, moved into the cropped frame: recalculated
     * for the crop region, clamped to its edges (#4), and sized to the region so focuspoint (and
     * svg-images' Focus* methods for SVGs) compute crops against the cropped frame.
     *
     * Shared by the raster and the SVG path of applyCropManipulation() (#11). Only a DBFile
     * variant gets it; an Image record keeps its own value.
     *
     * @param AssetContainer $variant The cropped variant
     * @param object $cropData Decoded CropData (originalX/Y/Width/Height)
     */
    private function withCroppedFocusPoint(AssetContainer $variant, object $cropData): void
    {
        // perform some recalculations
        $FPX_orig_relZeroBased = ($this->owner->FocusPointX +1) / 2; // eg at 100 of 200 width cropped from X 60 to 110px width (right offset 170, right margin 30)
        // The image's own size, via DBFocusPoint::getWidth()/getHeight(): FocusPointWidth/Height
        // are only a cache, which focuspoint fills once the record already exists (its second
        // write; publishing counts). On an image written once and left in draft they were 0,
        // and the focus point collapsed onto the crop's top-left corner.
        $imageWidth = $this->owner->FocusPoint ? $this->owner->FocusPoint->getWidth() : $this->owner->getWidth();
        $imageHeight = $this->owner->FocusPoint ? $this->owner->FocusPoint->getHeight() : $this->owner->getHeight();
//            $FPX_orig_abs = $FPX_orig_relZeroBased * $this->owner->FocusPointWidth; // eg at 100 of 200 width cropped from X 60 to 110px width (right offset 170, right margin 30)
        $FPX_orig_abs = $FPX_orig_relZeroBased * $imageWidth; // eg at 100 of 200 width cropped from X 60 to 110px width (right offset 170, right margin 30)
        $FPX_new_abs = $FPX_orig_abs - $cropData->originalX; // eg 100 (orig x) - 60 (left crop offset) = 40
        $FPX_new_relZeroBased = 1 / $cropData->originalWidth * $FPX_new_abs;
        $FPX_new_rel = $FPX_new_relZeroBased * 2 - 1;

        $FPY_orig_relZeroBased = ($this->owner->FocusPointY + 1) / 2;
//            $FPY_orig_abs = $FPY_orig_relZeroBased * $this->owner->FocusPointHeight;
        $FPY_orig_abs = $FPY_orig_relZeroBased * $imageHeight;
        $FPY_new_abs = $FPY_orig_abs - $cropData->originalY;
        $FPY_new_relZeroBased = 1 / $cropData->originalHeight * $FPY_new_abs;
        $FPY_new_rel = $FPY_new_relZeroBased * 2 - 1;
//var_dump("this->owner->FocusPointY: {$this->owner->FocusPointY}");
//var_dump("FPY_orig_relZeroBased = (this->owner->FocusPointY:{$this->owner->FocusPointY} + 1) / 2 = $FPY_orig_relZeroBased");
//var_dump("FPY_orig_abs = FPY_orig_relZeroBased * this->owner->FocusPointHeight:{$this->owner->FocusPointHeight} = $FPY_orig_abs");
//var_dump("FPY_new_abs = FPY_orig_abs:$FPY_orig_abs - cropData->originalY:{$cropData->originalY} = $FPY_new_abs");
//var_dump("FPY_new_relZeroBased = 1 / cropData->originalHeight:{$cropData->originalHeight} * FPY_new_abs:$FPY_new_abs = $FPY_new_relZeroBased");
//var_dump("FPY_new_rel = FPY_new_relZeroBased:$FPY_new_relZeroBased * 2 - 1 = $FPY_new_rel");
//die();

        # A focus point outside the crop region maps beyond the cropped frame (eg Y 1.37), so
        # clamp it to the frame's edge (#4). focuspoint clamps the offset when it renders, so the
        # output looked right, but the out-of-range value was stored on the variant and keyed
        # equivalent inputs to different variants.
        $FPX_new_rel = max(-1.0, min(1.0, $FPX_new_rel));
        $FPY_new_rel = max(-1.0, min(1.0, $FPY_new_rel));

        // Force refresh of new focus point for DBFile (Image dataobject uses its own value)
        if ($variant instanceof DBFile) {
            $newFocusPoint = DBFocusPoint::create();
            $newFocusPoint->setValue([
                'X'      => $FPX_new_rel,
                'Y'      => $FPY_new_rel,
                'Width'  => $cropData->originalWidth,
                'Height' => $cropData->originalHeight,
            ], $variant);
            $variant->FocusPoint = $newFocusPoint;
        }
    }

}
