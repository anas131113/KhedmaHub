# EXIF orientation samples

The same picture saved in each of the 8 EXIF orientations (`*_1.jpg` is upright, the others store
their pixels flipped and/or rotated and carry the Orientation tag that tells viewers how to turn them).
`FileUploadTest` uploads each one and checks the stored image comes out upright.

From https://github.com/recurser/exif-orientation-examples (MIT license, see LICENSE).
