
export default class MarkdownConfiguration {
    attributesOptions = {
        allowedAttributes: [
            'title', // tooltips
            'target', 'rel', // links
            'width', 'height', // images
            'colspan', 'rowspan', // tables
            'start', // lists
            'dir', 'lang', // text direction/language
            'class', 'id', // styles, anchor links
        ]
    };
}
