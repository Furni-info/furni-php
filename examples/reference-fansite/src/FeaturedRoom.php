<?php

declare(strict_types=1);

namespace FurniClub;

/**
 * Room illustrations for the homepage feature, rendered by Furni.info's experimental `/v0` room
 * renderer from a RoomSpec (a floor plan plus placed furni).
 *
 * A spec is an arrangement someone composed, not data about the bundle. It is only shown next to
 * the bundle whose items it uses, captioned as an illustration.
 */
final class FeaturedRoom
{
    /**
     * A 6×6 picnic room: a willow, a well, a pond, grass, a blanket with treats,
     * dragonflies, butterflies and pigeons. These are exactly the items of the fixture bundle
     * `sample_picnic_room`.
     */
    public const PICNIC_SPEC = 'eyJ2ZXJzaW9uIjoxLCJwbGFuIjoieHh4eHh4XHJ4MDAwMHhccngwMDAweFxyeDAwMDB4XHJ4MDAwMHhccnh4eHh4eCIsIml0ZW1zIjpbeyJjbGFzc25hbWUiOiJzdG9yaWVzX3NoYWtlc3BlYXJlX3RyZWUiLCJ4IjoyLCJ5IjoyLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoidmFsMTNfZ3Jhc3MiLCJ4IjoxLCJ5IjozLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoidmFsMTNfZ3Jhc3MiLCJ4IjozLCJ5IjozLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoidmFsMTNfZ3Jhc3MiLCJ4IjozLCJ5IjoxLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoianVuZ2xlX2MxNl90YWxsZ3Jhc3MiLCJ4IjoxLCJ5IjozLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoiYndfd2F0ZXJfMSIsIngiOjEsInkiOjEsInoiOjAsImRpciI6Mn0seyJjbGFzc25hbWUiOiJjb3VudHJ5X3dlbGwiLCJ4IjozLCJ5IjoxLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoicGljbmljX3BpbGxvdyIsIngiOjMsInkiOjMsInoiOjAsImRpciI6Mn0seyJjbGFzc25hbWUiOiJwaWNuaWNfZm9vZDIiLCJ4IjoyLCJ5IjozLCJ6IjowLCJkaXIiOjJ9LHsiY2xhc3NuYW1lIjoiZWFzdGVyX2MxOF9kcmFnb25mbGllcyIsIngiOjEsInkiOjQsInoiOjAsImRpciI6Mn0seyJjbGFzc25hbWUiOiJ0aWtpX2JmbGllcyIsIngiOjMsInkiOjMsInoiOjAsImRpciI6Mn0seyJjbGFzc25hbWUiOiJwYXJpczE1X3BpZ2VvbiIsIngiOjQsInkiOjIsInoiOjAsImRpciI6Mn1dLCJ3YWxscyI6eyJoaWRkZW4iOnRydWV9LCJkZWNvciI6eyJmbG9vciI6IjIwMSIsIndhbGxwYXBlciI6IjEwNyJ9fQ';

    /**
     * The classnames a spec places, so a page can check that an illustration really shows the
     * bundle's items before it uses it.
     *
     * @return list<string>
     */
    public static function classnames(string $spec): array
    {
        $json = base64_decode(strtr($spec, '-_', '+/'), true);
        $decoded = $json === false ? null : json_decode($json, true);
        $items = is_array($decoded) && is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) && is_string($item['classname'] ?? null)) {
                $out[$item['classname']] = true;
            }
        }

        return array_keys($out);
    }
}
