@livewire(filament('media-manager')->getMediaBrowser(), [
    'isPicker' => true,
    'multiple' => $multiple ?? false,
    'pickerId' => $pickerId,
])
