import { compileScript, compileTemplate, parse, rewriteDefault } from '@vue/compiler-sfc';

export function compileComponent(source, id) {
    const { descriptor } = parse(source);
    const script = compileScript(descriptor, { id });
    const template = compileTemplate({
        source: descriptor.template.content,
        filename: id + '.vue',
        id,
        compilerOptions: { hoistStatic: false },
    });
    if (template.errors.length) throw new Error(template.errors.join('\n'));
    return rewriteDefault(script.content, '__component') + '\n' + template.code
        + '\n__component.render = render;\nexport default __component;';
}
