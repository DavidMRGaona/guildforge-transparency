/**
 * Id of the heading of an assembly in the portal. The site's search links to it
 * (AssemblySearchSource on the server), so it never changes on its own.
 */
export function assemblyAnchor(id: string): string {
    return `transparency-assembly-${id}`;
}
